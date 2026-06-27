import os
import sys
import re
import subprocess

def install_and_import(package):
    try:
        __import__(package)
    except ImportError:
        print(f"Installing {package}...")
        subprocess.check_call([sys.executable, "-m", "pip", "install", package])

# Ensure required libraries are installed
install_and_import("pg8000")
install_and_import("bcrypt")

import pg8000
import bcrypt

def parse_config(config_path):
    config = {}
    if not os.path.exists(config_path):
        print(f"Error: {config_path} not found.")
        sys.exit(1)
        
    with open(config_path, 'r') as f:
        content = f.read()
        
    # Match define('KEY', 'VALUE') or define("KEY", "VALUE") or define('KEY', VALUE)
    matches = re.findall(r"define\s*\(\s*['\"]([^'\"]+)['\"]\s*,\s*['\"]([^'\"]+)['\"]\s*\)", content)
    for key, value in matches:
        config[key] = value
        
    # Also match numeric port
    port_match = re.search(r"define\s*\(\s*['\"]DB_PORT['\"]\s*,\s*(\d+)\s*\)", content)
    if port_match:
        config['DB_PORT'] = port_match.group(1)
        
    return config

def main():
    config_path = os.path.join(os.path.dirname(__file__), 'config.php')
    schema_path = os.path.join(os.path.dirname(__file__), 'schema.sql')
    
    print("Parsing config.php...")
    config = parse_config(config_path)
    
    db_host = config.get('DB_HOST')
    db_port = int(config.get('DB_PORT', 5432))
    db_name = config.get('DB_NAME')
    db_user = config.get('DB_USER')
    db_pass = config.get('DB_PASS')
    
    if 'your-supabase-project' in db_host or db_pass == 'your-db-password':
        print("\n[WARNING] Please configure your actual Supabase database connection details in config.php first!")
        sys.exit(1)
        
    print(f"Connecting to database at {db_host}:{db_port}...")
    try:
        conn = pg8000.connect(
            host=db_host,
            port=db_port,
            database=db_name,
            user=db_user,
            password=db_pass,
            timeout=10
        )
        cursor = conn.cursor()
        print("Connection successful!")
        
        print("Reading schema.sql...")
        with open(schema_path, 'r', encoding='utf-8') as f:
            sql = f.read()
            
        print("Executing schema...")
        # Execute queries (pg8000 doesn't support multiple queries in one execute unless we do it, but we can execute the full script)
        cursor.execute(sql)
        conn.commit()
        print("Schema executed successfully!")
        
        # Check if admin user exists
        admin_email = 'admin@oascs.edu.ng'
        cursor.execute("SELECT user_id FROM users WHERE email = %s", (admin_email,))
        admin = cursor.fetchone()
        
        if not admin:
            print("Creating default admin user...")
            admin_name = "System Administrator"
            password = b"AdminPass123!"
            # Generate bcrypt hash compatible with PHP's password_hash ($2y$ is used by PHP, Python bcrypt uses $2b$, they are compatible)
            salt = bcrypt.gensalt(rounds=12, prefix=b"2b")
            hashed = bcrypt.hashpw(password, salt).decode('utf-8')
            # Replace $2b$ prefix with $2y$ to ensure complete PHP compatibility just in case
            hashed = hashed.replace('$2b$', '$2y$', 1)
            
            cursor.execute(
                "INSERT INTO users (full_name, email, password_hash, role, password_changed) VALUES (%s, %s, %s, 'admin', TRUE)",
                (admin_name, admin_email, hashed)
            )
            conn.commit()
            print(f"\nDefault Admin User created successfully!")
            print(f"Email: {admin_email}")
            print(f"Password: AdminPass123!")
        else:
            print("Admin user already exists. Skipping administrator creation.")
            
        conn.close()
        print("\nMigration completed successfully!")
        
    except Exception as e:
        print(f"\n[ERROR] Migration failed: {e}")
        sys.exit(1)

if __name__ == '__main__':
    main()
