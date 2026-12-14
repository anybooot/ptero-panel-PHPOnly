# Ptero Panel PHPOnly

A PHP-based alternative interface for managing servers in the Pterodactyl ecosystem.

> **Project status:** Independent project under development. This is not an official Pterodactyl release. Verify compatibility with your existing Pterodactyl and Wings installation before using it in production.

## Table of contents

- [About the project](#about-the-project)
- [Technologies and requirements](#technologies-and-requirements)
- [Quick installation](#quick-installation)
- [Initial configuration](#initial-configuration)
- [Project structure](#project-structure)
- [Creating addons](#creating-addons)
- [Security](#security)
- [Troubleshooting](#troubleshooting)
- [Contributing](#contributing)
- [License and credits](#license-and-credits)

## About the project

Ptero Panel PHPOnly aims to provide a PHP implementation of a panel for managing servers in the Pterodactyl ecosystem.

The project's main principles are:

- PHP backend.
- HTML5 and CSS3 interface.
- Vanilla JavaScript, with no mandatory frontend framework.
- No React, Laravel, or Vue as the foundation of the interface.
- Integration with existing Pterodactyl infrastructure where the relevant features have been implemented and tested.

### Planned and available functionality

Depending on the implementation status of the version you are using, the panel may include:

- Dashboard and account management.
- Server management and console access.
- Server status and resource information.
- File manager.
- Startup parameter management.
- Database, backup, and schedule management.
- Administration of users, nodes, locations, Nests, Eggs, and allocations.
- Communication with Pterodactyl Wings, Docker, and WebSockets.

This list describes the project's intended scope. Do not assume that every listed feature is available in every version; check the actual implementation.

## Technologies and requirements

### Recommended requirements

- PHP **8.2 or newer**.
- MySQL 8+ or MariaDB.
- A web server with PHP support: Apache, Nginx with PHP-FPM, or a compatible shared hosting provider.
- PHP extensions required by the features you use:
  - `pdo` and `pdo_mysql`
  - `curl`
  - `openssl`
  - `json`
  - `mbstring`
- HTTPS enabled for your panel domain.

Some features may require additional PHP extensions or server configuration. Follow any requirements reported by the installer.

## Quick installation

The basic installation is designed to be completed in your browser. You should not need to create the first administrator account manually through a terminal.

1. Download the project archive from [GitHub](https://github.com/anybooot/ptero-panel-PHPOnly), or clone/download the repository.
2. Extract the archive and upload **all project files**, preserving the directory structure, to a hosting account that supports PHP 8.2 or newer.
3. Configure your domain or subdomain to serve the project's PHP entry point. If your hosting provider allows you to set the document root, use the `public/` directory. On shared hosting, preserve the project structure and the included `.htaccess` rules.
4. Open your domain in a browser. If the installer does not start automatically, try `/setup` or `setup.php`, depending on your hosting configuration.
5. Follow the instructions displayed by the installer.

**Important:** Do not upload only the `public/` directory. The application also needs the project's internal directories. At the same time, internal application files and directories must not be directly downloadable or accessible from the web.

### Using the installer

The setup wizard is the starting point for a new installation. In the browser:

1. Enter the basic settings requested by the installer.
2. Configure the database connection, if prompted.
3. Save the application configuration.
4. Create your first user account and assign it the administrator role using the option provided by the installer.
5. Finish setup and sign in to the panel with the account you created.

The exact field names and steps may differ between versions. If the wizard requests additional information, follow the instructions shown on screen.

### If the installer does not open

- Make sure your domain points to the correct project directory.
- Confirm that PHP 8.2 or newer is enabled.
- Make sure the required PHP extensions are installed and enabled.
- Check your `.htaccess` rules and the web server's rewrite configuration.
- Review your PHP and web server error logs.

## Initial configuration

After installation, sign in with your administrator account and review the panel's general settings.

Before connecting real servers:

- Configure the URLs and credentials required to connect to your Pterodactyl infrastructure.
- Verify that the panel can reach the nodes running Wings.
- Check network, firewall, and WebSocket settings.
- Confirm that server operations work as expected.
- Enable HTTPS and keep backups of your database and configuration.

If you are migrating from an existing Pterodactyl installation, create a backup before making changes and explicitly verify database schema compatibility. **Do not import a new schema over an existing database**, and do not run destructive operations unless you understand exactly what they change.

## Project structure

The repository's main directories and files include:

| Directory/file | Purpose |
|---|---|
| `assets/` | Static application resources |
| `database/` | Database-related files and resources |
| `public/` | Public entry point and web-accessible resources |
| `src/` | Application source code |
| `views/` | User interface views and templates |
| `index.php` | Project-root entry point |
| `setup.php` | Installation wizard entry point |
| `cli.php` | Interface for available command-line operations |
| `.env.example` | Example environment configuration |

Keep the directory structure intact when copying or updating the project.

## Creating addons

Addons provide a way to extend the panel without mixing extension code into the core application.

### Before you start

1. Inspect the file in the project that defines or loads addons. Check exactly how extensions are discovered.
2. Follow the directory naming, file naming, and metadata format expected by the current implementation.
3. Check which integration points the addon loader provides. Do not assume that every PHP file placed in a directory will be loaded automatically.

### Recommended addon workflow

1. Create a separate directory for your addon in the location recognized by the add-on system in your version of the panel.
2. Add the identification or manifest file required by the loader, including the addon's name, version, and description if those fields are required.
3. Create the PHP entry file using the signature and loading mechanism defined by the project.
4. Keep the addon's PHP code, templates, stylesheets, and scripts inside its own directory.
5. Use the panel's public APIs and functions where available. Avoid modifying core files.
6. Test the addon on a development installation before enabling it on a live panel.

### Example directory layout

The following is a conceptual example of how an addon could be organized. **It is not a guaranteed manifest format or API for the current panel version.** Adapt the names and files to the actual loader implementation in the repository.

```text
my-addon/
├── addon.json       # Addon metadata, if required by the loader
├── main.php         # Entry point, following the loader's requirements
├── views/           # Addon templates and views
├── assets/
│   ├── css/
│   └── js/
└── README.md        # Addon documentation
```

### Addon development recommendations

- Use unique names for addons, functions, classes, and constants.
- Validate and sanitize all user-provided input.
- Use parameterized SQL queries (PDO); never concatenate user input into SQL statements.
- Check user roles and permissions before performing administrative actions.
- Protect state-changing actions against CSRF using the project's security mechanisms.
- Never expose API keys, passwords, tokens, or connection details.
- Do not accept and execute arbitrary user-supplied code or dynamically evaluate PHP.
- Document installation, configuration, permissions, and uninstallation.
- State which panel versions the addon has been tested with.

### Important note about addon compatibility

Addon documentation must match the actual implementation of the add-on loader in the repository. Until that contract is explicitly documented, the example above should be treated as an organizational suggestion, not as an addon that can be installed simply by copying the folder.

## Security

- Always use HTTPS.
- Use strong passwords for administrator accounts and database users.
- Never publish your `.env` file or commit it to Git.
- Do not expose logs, configuration files, or internal application directories publicly.
- Grant write permissions only to directories that actually need them.
- Keep the panel and its addons up to date.
- Back up your data before updates, migrations, or addon installations.
- Install addons only from sources you trust.

## Troubleshooting

### The page is blank or returns HTTP 500

Check your PHP version, enabled extensions, and PHP/web server logs. Enable detailed error display only temporarily in a development environment; never leave detailed errors publicly visible.

### The `/setup` route returns 404

Check that `setup.php` exists, that your domain points to the project, and that rewrite rules are enabled. You can also try opening `setup.php` directly.

### The installer cannot save settings

Check the permissions of directories the application needs to write to and confirm that your hosting provider allows the required PHP extensions.

### The panel cannot communicate with Wings

Check the node URL, API credentials, TLS certificate, firewall rules, and connectivity between the web server and the node.

### The live console does not work

Check WebSocket support in your web server or reverse proxy configuration, along with your firewall rules.

## Contributing

Contributions are welcome. For larger changes, open a discussion or issue in the repository first.

- Follow the existing coding style.
- Do not include secrets or personal configuration.
- Test your changes before submitting a Pull Request.
- Document new features and configuration changes.

## License and credits

See the `LICENSE.md` file in the repository for the applicable license terms.

Ptero Panel PHPOnly is an independent project built for the Pterodactyl ecosystem. Pterodactyl and associated trademarks belong to their respective owners. This project is not an official Pterodactyl release.

Repository: https://github.com/anybooot/ptero-panel-PHPOnly
