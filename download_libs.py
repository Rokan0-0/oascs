import os
import urllib.request
import zipfile
import shutil

def download_and_extract(url, dest_dir, rename_to=None):
    zip_path = "temp.zip"
    print(f"Downloading {url}...")
    try:
        urllib.request.urlretrieve(url, zip_path)
        print("Extracting...")
        with zipfile.ZipFile(zip_path, 'r') as zip_ref:
            zip_ref.extractall("temp_extract")
            
        # Find the extracted folder
        extracted_dirs = [d for d in os.listdir("temp_extract") if os.path.isdir(os.path.join("temp_extract", d))]
        if not extracted_dirs:
            raise Exception("No directory found in zip file")
            
        src_path = os.path.join("temp_extract", extracted_dirs[0])
        
        # Ensure destination parent exists
        os.makedirs(os.path.dirname(dest_dir), exist_ok=True)
        
        if os.path.exists(dest_dir):
            shutil.rmtree(dest_dir)
            
        shutil.move(src_path, dest_dir)
        print(f"Successfully installed to {dest_dir}")
        
    except Exception as e:
        print(f"Error installing library: {e}")
    finally:
        # Cleanup
        if os.path.exists(zip_path):
            os.remove(zip_path)
        if os.path.exists("temp_extract"):
            shutil.rmtree("temp_extract")

def main():
    project_dir = os.path.dirname(os.path.abspath(__file__))
    vendor_dir = os.path.join(project_dir, "vendor")
    
    # 1. PHPMailer
    phpmailer_url = "https://github.com/PHPMailer/PHPMailer/archive/refs/tags/v6.9.1.zip"
    phpmailer_dest = os.path.join(vendor_dir, "phpmailer")
    download_and_extract(phpmailer_url, phpmailer_dest)
    
    # 2. TCPDF
    tcpdf_url = "https://github.com/tecnickcom/TCPDF/archive/refs/tags/6.6.2.zip"
    tcpdf_dest = os.path.join(vendor_dir, "tcpdf")
    download_and_extract(tcpdf_url, tcpdf_dest)

if __name__ == "__main__":
    main()
