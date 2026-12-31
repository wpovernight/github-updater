# GitHubUpdater

Enable WordPress to check for and update plugins hosted on GitHub. A modified version of the original GitHubUpdater created by Ryan Sechrest.

## Requirements

- PHP 8.1 or higher
- WordPress 5.9 or higher
- A public GitHub repository (private repositories are not supported)

## Important: PHP version requirement

This library uses PHP 8.1 syntax (typed properties, `match`, union types, etc.). Plugins that bundle this library **must** declare `Requires PHP: 8.1` in their plugin header. Without this header, WordPress will allow the plugin to be installed on older PHP versions, causing a fatal error.

## Usage

```php
if ( ! class_exists( '\\WPO\\GitHubUpdater\\GitHubUpdater' ) && file_exists( $github_updater_file ) ) {
	require_once $github_updater_file;
}

if ( class_exists( '\\WPO\\GitHubUpdater\\GitHubUpdater' ) ) {
	$updater = new \WPO\GitHubUpdater\GitHubUpdater( plugin_basename( __FILE__ ) );
	$updater->setChangelog( 'CHANGELOG.md' );
	$updater->add();
}
```

The plugin header must include:

```
 * Version:           1.0.0
 * Update URI:        https://github.com/<owner>/<repo>
```

The release zip must be named `<repo>.<version>.zip` and attached to a GitHub release tagged `v<version>`.

## Version behavior

- Only stable versions are offered. Versions with a suffix (e.g. `1.1.0-beta.1`, `2.0.0-rc.1`) are never offered as updates.
- The release zip is verified with a HEAD request before an update is offered.
- `Tested up to`, `Requires at least`, and `Requires PHP` are read from the remote plugin header.

## Attribution

Original project: [https://github.com/ryansechrest/github-updater-demo](https://github.com/ryansechrest/github-updater-demo)

We acknowledge and appreciate the work of Ryan Sechrest in creating the original GitHubUpdater.
