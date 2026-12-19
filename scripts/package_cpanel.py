"""
AK23 Studio Kits - cPanel Production Packager (v2.0)
Generates a 100% Linux/POSIX compliant ZIP archive ready for cPanel uploads:
1. Unix host system flag (create_system = 3) on every single entry
2. Strict POSIX permissions:
   - Directories: 0755 (drwxr-xr-x) with S_IFDIR
   - Regular files: 0644 (-rw-r--r--) with S_IFREG
   - Shell scripts: 0755 (-rwxr-xr-x) with S_IFREG
3. Dual MS-DOS directory flag (0x10) for maximum extractor compatibility
4. Normalized forward slash (/) paths with trailing slash for directories
5. Complete asset and code tree: React SPA (dist/ & assets/), API (api/),
   Dashboard (dashboard/), Vendor dependencies (vendor/), Uploads (uploads/),
   Database migrations (database/), Storage keys & structure (storage/),
   Server permission repair utility (fix_permissions.php)
6. Excludes dev files: node_modules, tests, .git, .vscode, .cache, .tmp, .bak
7. Post-build integrity verification of POSIX attributes
"""

import os
import sys
import stat
import zipfile
import time

WORKSPACE_ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), ".."))
OUTPUT_ZIP = os.path.join(WORKSPACE_ROOT, "ak23studiokits_cpanel.zip")

# Individual root files required for production
ROOT_FILES = [
    ".htaccess",
    ".env",
    ".env.production",
    ".env.example",
    "index.php",
    "index.html",
    "favicon.png",
    "logo.png",
    "developer.md",
    "webhook_selcom.php",
    "fix_permissions.php",
    "composer.json",
    "package.json",
]

# Core production directories
DIRECTORIES = [
    "api",
    "assets",
    "dashboard",
    "dist",
    "public",
    "vendor",
    "database",
    "storage",
    "uploads",
    "scripts",
    ".well-known",
]

# Excluded directory names
EXCLUDE_DIRS = {
    "node_modules",
    ".git",
    ".vscode",
    ".gemini",
    "tests",
    ".system_generated",
}

# Excluded specific files
EXCLUDE_FILES = {
    "ak23studiokits_cpanel.zip",
    "ak23studiokits_production_deploy.zip",
    "package_cpanel.py",
    "package_cpanel.ps1",
    "package_production.php",
    "database.sqlite",
    ".DS_Store",
    "Thumbs.db",
}

# Excluded extensions
EXCLUDE_EXTENSIONS = {
    ".cache",
    ".tmp",
    ".log",
    ".bak",
}

def get_zip_info(arc_name: str, is_directory: bool = False, is_executable: bool = False) -> zipfile.ZipInfo:
    """Create a POSIX/Unix ZipInfo record with strict Linux permissions."""
    zinfo = zipfile.ZipInfo(arc_name)
    zinfo.date_time = time.localtime(time.time())[:6]
    zinfo.create_system = 3  # 3 = UNIX host system
    zinfo.compress_type = zipfile.ZIP_DEFLATED

    if is_directory:
        # S_IFDIR (0o040000) | 0755 (drwxr-xr-x)
        zinfo.external_attr = (stat.S_IFDIR | 0o755) << 16
        zinfo.external_attr |= 0x10  # MS-DOS directory attribute flag
    elif is_executable:
        # S_IFREG (0o100000) | 0755 (-rwxr-xr-x)
        zinfo.external_attr = (stat.S_IFREG | 0o755) << 16
    else:
        # S_IFREG (0o100000) | 0644 (-rw-r--r--)
        zinfo.external_attr = (stat.S_IFREG | 0o644) << 16

    return zinfo

def verify_archive(zip_path: str):
    """Inspect the generated archive to verify Linux permissions."""
    print("\n[*] Verifying POSIX permissions and archive integrity...")
    with zipfile.ZipFile(zip_path, "r") as zf:
        infolist = zf.infolist()
        total_entries = len(infolist)
        dirs_checked = 0
        files_checked = 0
        exec_checked = 0
        non_unix = 0
        bad_perms = 0

        for item in infolist:
            if item.create_system != 3:
                non_unix += 1

            mode = item.external_attr >> 16
            if item.is_dir() or item.filename.endswith("/"):
                dirs_checked += 1
                if (mode & 0o777) != 0o755:
                    bad_perms += 1
            else:
                files_checked += 1
                if item.filename.endswith(".sh"):
                    exec_checked += 1
                    if (mode & 0o777) != 0o755:
                        bad_perms += 1
                else:
                    if (mode & 0o777) != 0o644:
                        bad_perms += 1

        print(f"  -> Total Entries: {total_entries}")
        print(f"  -> Directories Verified (0755): {dirs_checked}")
        print(f"  -> Regular Files Verified (0644): {files_checked - exec_checked}")
        print(f"  -> Shell Scripts Verified (0755): {exec_checked}")
        print(f"  -> Non-Unix Entries: {non_unix} (expected 0)")
        print(f"  -> Invalid Permissions: {bad_perms} (expected 0)")

        if non_unix == 0 and bad_perms == 0:
            print("  [OK] 100% Linux/cPanel POSIX Compliance Confirmed!")
        else:
            print("  [WARN] Some entries may not conform strictly to Linux expectations.")

def build_package():
    print("=" * 70)
    print("AK23 STUDIO KITS - CPANEL PRODUCTION ARCHIVE BUILDER")
    print("=" * 70)
    print(f"[*] Workspace Root: {WORKSPACE_ROOT}")
    print(f"[*] Destination:    {OUTPUT_ZIP}")

    if os.path.exists(OUTPUT_ZIP):
        try:
            os.remove(OUTPUT_ZIP)
            print(f"[+] Cleaned up previous archive: {os.path.basename(OUTPUT_ZIP)}")
        except Exception as e:
            print(f"[-] Could not delete existing archive: {e}")

    added_dirs = set()
    total_files = 0
    total_bytes = 0

    with zipfile.ZipFile(OUTPUT_ZIP, "w", compression=zipfile.ZIP_DEFLATED, compresslevel=9) as zf:
        # 1. Add essential root files
        print("\n[*] Packaging root files...")
        for fname in ROOT_FILES:
            full_path = os.path.join(WORKSPACE_ROOT, fname)
            if os.path.exists(full_path):
                arc_name = fname.replace("\\", "/")
                is_exec = fname.endswith(".sh")
                zinfo = get_zip_info(arc_name, is_directory=False, is_executable=is_exec)
                with open(full_path, "rb") as f:
                    data = f.read()
                zf.writestr(zinfo, data)
                total_files += 1
                total_bytes += len(data)
                print(f"  [+] {arc_name:24} ({len(data):,} bytes)")
            else:
                print(f"  [-] Skipped optional file: {fname}")

        # 2. Add directories recursively
        print("\n[*] Packaging application directories...")
        for dname in DIRECTORIES:
            dir_full = os.path.join(WORKSPACE_ROOT, dname)
            if not os.path.exists(dir_full):
                print(f"  [-] Directory not found: {dname}")
                continue

            dir_file_count = 0
            dir_bytes = 0

            for root, dirs, files in os.walk(dir_full):
                # Filter out excluded directories in-place
                dirs[:] = [d for d in dirs if d not in EXCLUDE_DIRS]

                rel_dir = os.path.relpath(root, WORKSPACE_ROOT).replace("\\", "/")
                if rel_dir != ".":
                    arc_dir = rel_dir.rstrip("/") + "/"
                    if arc_dir not in added_dirs:
                        zinfo = get_zip_info(arc_dir, is_directory=True)
                        zf.writestr(zinfo, b"")
                        added_dirs.add(arc_dir)

                for f in files:
                    # Check exclusions
                    if f in EXCLUDE_FILES:
                        continue

                    _, ext = os.path.splitext(f)
                    if ext.lower() in EXCLUDE_EXTENSIONS:
                        continue

                    # Skip rate-limit cache runtime files
                    if "storage/cache/ratelimit" in rel_dir and ext.lower() == ".cache":
                        continue

                    fpath = os.path.join(root, f)
                    arc_file = os.path.relpath(fpath, WORKSPACE_ROOT).replace("\\", "/")
                    is_exec = f.endswith(".sh")
                    zinfo = get_zip_info(arc_file, is_directory=False, is_executable=is_exec)

                    with open(fpath, "rb") as fp:
                        data = fp.read()
                    zf.writestr(zinfo, data)
                    total_files += 1
                    total_bytes += len(data)
                    dir_file_count += 1
                    dir_bytes += len(data)

            print(f"  [+] {dname:16} ({dir_file_count} files, {dir_bytes / (1024 * 1024):.2f} MB)")

    size_mb = os.path.getsize(OUTPUT_ZIP) / (1024 * 1024)
    print("\n" + "=" * 70)
    print("[SUCCESS] cPanel Archive Packaged Successfully!")
    print(f"  File:         {os.path.basename(OUTPUT_ZIP)}")
    print(f"  Path:         {OUTPUT_ZIP}")
    print(f"  Total Files:  {total_files:,}")
    print(f"  Total Dirs:   {len(added_dirs):,}")
    print(f"  Archive Size: {size_mb:.2f} MB")
    print("=" * 70)

    # 3. Post-build POSIX verification
    verify_archive(OUTPUT_ZIP)

if __name__ == "__main__":
    build_package()
