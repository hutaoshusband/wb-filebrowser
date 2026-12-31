# Application architecture

[Setup and testing](README.md) | [Bootstrap](app/bootstrap.php) | [Installer](install.sh)

## Request flow

The PHP entry points in index.php, api/ and share/ use the application code in app/. The bootstrap sets WB_ROOT and WB_STORAGE and loads the database, authentication and file-management components. The Vue source lives in frontend/. Run npm run build to regenerate browser assets.

## Storage boundary

The default storage/ tree holds private state, including configuration, uploads, sessions and the SQLite database when selected. The PHP runtime needs write access. Keep application code read-only for that account where possible. Deny direct HTTP access to private data in the web server configuration. File permissions alone cannot prevent an HTTP server running as the same user from reading the files.

## Installation and upgrades

Use install.sh for a fresh installation. On existing installations, back up the database and storage together, verify the restore in isolation and preserve private state when updating code. Review [the README](README.md) for database options, build commands and test prerequisites. Run destructive tests only in disposable checkouts.
