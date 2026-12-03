# Install VazinCMS

## In your hosting control panel

Use hosting with PHP 8.2 or newer and the `pdo_sqlite`, `mbstring`, `curl`, `openssl` and `simplexml` extensions. Your domain needs HTTPS. The installer uses a private SQLite database inside the site directory.

1. Download the named ZIP and checksum from [GitHub Releases](https://github.com/MohammadVazin/VazinCMS/releases/latest). Compare the ZIP's SHA-256 with the checksum and extract it into a fresh directory using the hosting file manager.
2. Set the domain's document root to the extracted site's `public/` subdirectory. Apache can use the provided `.htaccess` if rewrites are enabled. On Nginx configure the host to send routes for missing files to `public/index.php`. PHP must be able to write to the extracted directory and to `storage/` and `public/uploads/`.
3. Use your file manager to copy `vazincms-setup.example.ini` to `vazincms-setup.ini` next to `VERSION`, above `public/`. Set `site_url` to the domain's HTTPS origin and set `setup_key` to a new random key of 32 to 128 characters from your password manager. The key can use letters, numbers, `.`, `_`, `~` and `-`.
4. Open `/install` on that domain. Enter the setup key, site details, and a separate administrator password. After installation, sign in at `/login` using the administrator credentials entered in the form.

The setup form closes after the site is created. If your file manager still shows `vazincms-setup.ini` after a successful install, remove that file. Keep the site's `.env` and `storage/` outside the web root.

If the form stays closed, verify that the document root is exactly `public/`, HTTPS reaches PHP as HTTPS, and the URL in the setup file matches the browser address. For hosting that offers only a fixed document root, ask the provider to point a domain or subdomain at the site's `public/` directory.

## From a terminal

See the [terminal quick start](../README.md#install-a-new-site). Use a new directory and run the command as the user that runs PHP for that site.
