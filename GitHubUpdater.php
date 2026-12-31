<?php

namespace WPO\GitHubUpdater;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Enable WordPress to check for and update a custom plugin that's hosted in
 * either a public or private repository on GitHub.
 *
 * @author Ryan Sechrest (modified by WP Overnight)
 * @package WPO\GitHubUpdater
 * @version 2.0.0
 */
class GitHubUpdater {

	/**
	 * Absolute or relative path to plugin file containing plugin header.
	 *
	 * @var string
	 */
	private string $file = '';

	/**
	 * GitHub URL built from the Update URI header.
	 *
	 * @var string
	 */
	private string $gitHubUrl = '';

	/**
	 * GitHub path (owner/repo).
	 *
	 * @var string
	 */
	private string $gitHubPath = '';

	/**
	 * GitHub organization or user.
	 *
	 * @var string
	 */
	private string $gitHubOrg = '';

	/**
	 * GitHub repository name.
	 *
	 * @var string
	 */
	private string $gitHubRepo = '';

	/**
	 * GitHub branch.
	 *
	 * @var string
	 */
	private string $gitHubBranch = 'main';

	/**
	 * GitHub access token for private repositories.
	 *
	 * @var string
	 */
	private string $gitHubAccessToken = '';

	/**
	 * Plugin file relative to the plugins directory.
	 *
	 * @var string
	 */
	private string $pluginFile = '';

	/**
	 * Plugin directory name.
	 *
	 * @var string
	 */
	private string $pluginDir = '';

	/**
	 * Plugin main file name.
	 *
	 * @var string
	 */
	private string $pluginFilename = '';

	/**
	 * Plugin slug used for the plugins_api request.
	 *
	 * @var string
	 */
	private string $pluginSlug = '';

	/**
	 * Plugin URL from the Plugin URI header.
	 *
	 * @var string
	 */
	private string $pluginUrl = '';

	/**
	 * Installed plugin version.
	 *
	 * @var string
	 */
	private string $pluginVersion = '';

	/**
	 * Relative path to plugin icon from plugin root.
	 *
	 * @var string
	 */
	private string $pluginIcon = '';

	/**
	 * Relative path to small plugin banner from plugin root.
	 *
	 * @var string
	 */
	private string $pluginBannerSmall = '';

	/**
	 * Relative path to large plugin banner from plugin root.
	 *
	 * @var string
	 */
	private string $pluginBannerLarge = '';

	/**
	 * Changelog file name to use for populating the plugin details modal.
	 *
	 * @var string
	 */
	private string $changelog = '';

	/**
	 * Whether the debugger is enabled.
	 *
	 * @var bool
	 */
	private bool $enableDebugger = false;

	/**
	 * Whether the plugin header has been loaded and validated.
	 *
	 * @var bool
	 */
	private bool $headerLoaded = false;

	/**
	 * Whether the plugin header is valid.
	 *
	 * @var bool
	 */
	private bool $headerValid = false;

	/**
	 * Error message when the plugin header is invalid.
	 *
	 * @var string
	 */
	private string $headerError = '';

	/**************************************************************************/

	/**
	 * Constructor.
	 *
	 * @param string $file Absolute or relative path to the plugin file.
	 */
	public function __construct( string $file ) {
		$this->file = $file;
	}

	/**
	 * Set GitHub access token.
	 *
	 * @param string $accessToken GitHub personal access token.
	 * @return self
	 */
	public function setAccessToken( string $accessToken ): self {
		$this->gitHubAccessToken = $accessToken;
		return $this;
	}

	/**
	 * Set GitHub branch of plugin.
	 *
	 * @param string $branch Branch name.
	 * @return self
	 */
	public function setBranch( string $branch ): self {
		$this->gitHubBranch = $branch;
		return $this;
	}

	/**
	 * Set relative path to plugin icon from plugin root.
	 *
	 * @param string $file Relative path to icon file.
	 * @return self
	 */
	public function setPluginIcon( string $file ): self {
		$this->pluginIcon = ltrim( $file, '/' );
		return $this;
	}

	/**
	 * Set relative path to small plugin banner from plugin root.
	 *
	 * @param string $file Relative path to small banner file.
	 * @return self
	 */
	public function setPluginBannerSmall( string $file ): self {
		$this->pluginBannerSmall = ltrim( $file, '/' );
		return $this;
	}

	/**
	 * Set relative path to large plugin banner from plugin root.
	 *
	 * @param string $file Relative path to large banner file.
	 * @return self
	 */
	public function setPluginBannerLarge( string $file ): self {
		$this->pluginBannerLarge = ltrim( $file, '/' );
		return $this;
	}

	/**
	 * Set changelog to use for plugin detail modal.
	 *
	 * @param string $changelog Changelog file name.
	 * @return self
	 */
	public function setChangelog( string $changelog ): self {
		$this->changelog = $changelog;
		return $this;
	}

	/**
	 * Enable GitHubUpdater debugger.
	 *
	 * @return self
	 */
	public function enableDebugger(): self {
		$this->enableDebugger = true;
		return $this;
	}

	/**
	 * Add update mechanism to plugin.
	 *
	 * Registers all hooks unconditionally. The plugin header is read and
	 * validated lazily at first use inside each hook callback.
	 *
	 * @return void
	 */
	public function add(): void {
		$this->registerHooks();
		$this->registerAdminNotice();
	}

	/**************************************************************************/

	/**
	 * Register all WordPress hooks.
	 *
	 * @return void
	 */
	private function registerHooks(): void {
		add_filter( 'plugins_api', array( $this, '_buildPluginDetailsResult' ), 10, 3 );
		add_filter( 'update_plugins_github.com', array( $this, '_checkPluginUpdates' ), 10, 3 );
		add_filter( 'upgrader_install_package_result', array( $this, '_moveUpdatedPlugin' ), 10, 2 );
	}

	/**
	 * Register the admin notice for invalid plugin headers.
	 *
	 * The notice is only displayed on the Plugins and Updates screens to
	 * users who can update plugins, so the header is not read on other pages.
	 *
	 * @return void
	 */
	private function registerAdminNotice(): void {
		add_action( 'admin_notices', array( $this, '_adminNotice' ) );
		add_action( 'network_admin_notices', array( $this, '_adminNotice' ) );
	}

	/**
	 * Display an admin notice when the plugin header is invalid.
	 *
	 * Only runs on the Plugins and Updates screens for users with the
	 * update_plugins capability.
	 *
	 * @return void
	 */
	public function _adminNotice(): void {
		if ( ! current_user_can( 'update_plugins' ) ) {
			return;
		}

		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'plugins', 'update-core', 'plugins-network', 'update-core-network' ), true ) ) {
			return;
		}

		if ( $this->ensureHeaderValid() ) {
			return;
		}

		$plugin_file = $this->pluginFile ? $this->pluginFile : $this->file;

		echo '<div class="notice notice-error">';
		echo '<p>';
		echo wp_kses(
			sprintf(
				/* translators: 1: plugin file path, 2: error message. */
				__( 'GitHub Updater: plugin %1$s has an invalid header. %2$s', 'github-updater' ),
				'<b>' . esc_html( $plugin_file ) . '</b>',
				esc_html( $this->headerError )
			),
			array( 'b' => array() )
		);
		echo '</p>';
		echo '</div>';
	}

	/**************************************************************************/

	/**
	 * Hook to build plugin details result for the details modal.
	 *
	 * @param mixed  $result Default result value.
	 * @param mixed  $action Requested action.
	 * @param mixed  $args   Request arguments.
	 * @return mixed
	 */
	public function _buildPluginDetailsResult( $result, $action, $args ) {
		if ( ! $this->ensureHeaderValid() ) {
			return $result;
		}

		if ( 'plugin_information' !== $action ) {
			return $result;
		}

		if ( ! is_object( $args ) || ! isset( $args->slug ) || $args->slug !== $this->pluginSlug ) {
			return $result;
		}

		$file_contents = $this->getRemotePluginFileContents( $this->pluginFilename );
		if ( ! $file_contents ) {
			return $result;
		}

		$fields = $this->extractPluginHeaderFields(
			array(
				'Plugin Name'       => 'text',
				'Plugin URI'        => 'text',
				'Version'           => 'version',
				'Author'            => 'text',
				'Author URI'        => 'text',
				'Tested up to'      => 'version',
				'Requires at least' => 'version',
				'Requires PHP'      => 'version',
			),
			$file_contents
		);

		if ( empty( $fields['Version'] ) ) {
			return $result;
		}

		$data = array(
			'name'         => $fields['Plugin Name'],
			'slug'         => $this->pluginSlug,
			'version'      => $fields['Version'],
			'requires'     => $fields['Requires at least'],
			'tested'       => $this->normalizeTestedVersion( $fields['Tested up to'] ),
			'requires_php' => $fields['Requires PHP'],
			'homepage'     => $fields['Plugin URI'],
			'sections'     => array(),
		);

		$author = '';
		if ( $fields['Author'] && $fields['Author URI'] ) {
			$author = sprintf(
				'<a href="%s">%s</a>',
				esc_url( $fields['Author URI'] ),
				esc_html( $fields['Author'] )
			);
		} elseif ( $fields['Author'] ) {
			$author = esc_html( $fields['Author'] );
		}

		if ( $author ) {
			$data['author'] = $author;
		}

		$banner_small = $this->getPluginBannerSmall();
		if ( $banner_small ) {
			$data['banners']['low'] = $banner_small;
		}

		$banner_large = $this->getPluginBannerLarge();
		if ( $banner_large ) {
			$data['banners']['high'] = $banner_large;
		}

		$changelog = $this->getChangelog();
		if ( $changelog ) {
			$data['sections']['changelog'] = $changelog;
		}

		$this->logStart( '_buildPluginDetailsResult', 'plugins_api' );
		$this->logValue( 'Return $result', $data );
		$this->logFinish( '_buildPluginDetailsResult' );

		return (object) $data;
	}

	/**************************************************************************/

	/**
	 * Hook to check for plugin updates.
	 *
	 * @param mixed  $update Current update data.
	 * @param mixed  $data   Plugin data.
	 * @param mixed  $file   Plugin file.
	 * @return mixed
	 */
	public function _checkPluginUpdates( $update, $data, $file ) {
		if ( ! $this->ensureHeaderValid() ) {
			return $update;
		}

		if ( ! is_string( $file ) || $file !== $this->pluginFile ) {
			return $update;
		}

		$this->logStart( '_checkPluginUpdates', 'update_plugins_github.com' );

		// Build the base plugin data with the INSTALLED version and an empty
		// package. When no update is available, WordPress puts this in
		// no_update, so the auto-update link stays on the Plugins page.
		$plugin_data = array(
			'id'          => $this->gitHubUrl,
			'slug'        => $this->pluginSlug,
			'plugin'      => $this->pluginFile,
			'new_version' => $this->pluginVersion,
			'version'     => $this->pluginVersion,
			'url'         => $this->pluginUrl,
			'package'     => '',
		);

		$file_contents = $this->getRemotePluginFileContents( $this->pluginFilename );
		if ( ! $file_contents ) {
			$this->log( 'Could not retrieve remote plugin file.' );
			$this->logFinish( '_checkPluginUpdates' );
			return $plugin_data;
		}

		$fields = $this->extractPluginHeaderFields(
			array(
				'Version'           => 'version',
				'Tested up to'      => 'version',
				'Requires at least' => 'version',
				'Requires PHP'      => 'version',
			),
			$file_contents
		);

		// Add remote header fields to the plugin data.
		$plugin_data['tested']       = $this->normalizeTestedVersion( $fields['Tested up to'] );
		$plugin_data['requires']     = $fields['Requires at least'];
		$plugin_data['requires_php'] = $fields['Requires PHP'];

		$new_version = $fields['Version'];
		if ( ! $new_version ) {
			$this->log( 'No remote version found.' );
			$this->logFinish( '_checkPluginUpdates' );
			return $plugin_data;
		}

		// Never offer a version with a suffix (e.g. -beta.1, -rc.1, -i12.1).
		if ( $this->hasVersionSuffix( $new_version ) ) {
			$this->log( sprintf( 'Remote version %s has a suffix, not offering update.', $new_version ) );
			$this->logFinish( '_checkPluginUpdates' );
			return $plugin_data;
		}

		// Only offer an update if the remote version is higher.
		if ( version_compare( $new_version, $this->pluginVersion, '<=' ) ) {
			$this->log( sprintf( 'Remote version %s is not newer than installed %s.', $new_version, $this->pluginVersion ) );
			$this->logFinish( '_checkPluginUpdates' );
			return $plugin_data;
		}

		// Check that the release zip exists before offering the update.
		$package = $this->getRemotePluginZipFile( $new_version );
		if ( ! $this->remoteZipExists( $package ) ) {
			$this->log( sprintf( 'Release zip not found at %s, not offering update.', $package ) );
			$this->logFinish( '_checkPluginUpdates' );
			return $plugin_data;
		}

		// Update available: use the new version and package.
		$plugin_data['new_version'] = $new_version;
		$plugin_data['version']     = $new_version;
		$plugin_data['package']     = $package;

		$plugin_icon = $this->getPluginIcon();
		if ( $plugin_icon ) {
			$plugin_data['icons'] = array( 'default' => $plugin_icon );
		}

		$this->logValue( 'Return', $plugin_data );
		$this->logFinish( '_checkPluginUpdates' );

		return $plugin_data;
	}

	/**************************************************************************/

	/**
	 * Hook to move the updated plugin to the correct directory.
	 *
	 * @param mixed $result  Installation result.
	 * @param mixed $options Upgrade options.
	 * @return mixed
	 */
	public function _moveUpdatedPlugin( $result, $options ) {
		if ( ! $this->ensureHeaderValid() ) {
			return $result;
		}

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( ! is_array( $result ) || ! is_array( $options ) ) {
			return $result;
		}

		$plugin_file = $options['plugin'] ?? '';
		if ( $plugin_file !== $this->pluginFile ) {
			return $result;
		}

		$this->logStart( '_moveUpdatedPlugin', 'upgrader_install_package_result' );

		$new_plugin_path = $result['destination'] ?? '';
		if ( ! $new_plugin_path || ! is_string( $new_plugin_path ) ) {
			$this->logFinish( '_moveUpdatedPlugin' );
			return $result;
		}

		$plugin_root_path = $result['local_destination'] ?? WP_PLUGIN_DIR;
		$old_plugin_path  = trailingslashit( $plugin_root_path ) . $this->pluginDir;

		// Do nothing if the folder is already correct. WordPress returns the
		// destination with a trailing slash, so normalize both paths before
		// comparing.
		$normalized_new = untrailingslashit( wp_normalize_path( $new_plugin_path ) );
		$normalized_old = untrailingslashit( wp_normalize_path( $old_plugin_path ) );

		if ( $normalized_new === $normalized_old ) {
			$this->log( 'Plugin folder is already correct, no move needed.' );
			$this->logFinish( '_moveUpdatedPlugin' );
			return $result;
		}

		$moved = $this->moveDirectory( $new_plugin_path, $old_plugin_path );
		if ( is_wp_error( $moved ) ) {
			$this->log( 'Failed to move plugin directory: ' . $moved->get_error_message() );
			$this->logFinish( '_moveUpdatedPlugin' );
			return $moved;
		}

		$result['destination']      = $old_plugin_path;
		$result['destination_name'] = $this->pluginDir;
		$result['remote_destination'] = $old_plugin_path;

		$this->logValue( 'Return', $result );
		$this->logFinish( '_moveUpdatedPlugin' );

		return $result;
	}

	/**************************************************************************/

	/**
	 * Load and validate the plugin header lazily.
	 *
	 * @return bool Whether the header is valid.
	 */
	private function ensureHeaderValid(): bool {
		if ( $this->headerLoaded ) {
			return $this->headerValid;
		}

		$this->headerLoaded = true;
		$this->loadHeader();

		return $this->headerValid;
	}

	/**
	 * Read and validate the plugin header.
	 *
	 * @return void
	 */
	private function loadHeader(): void {
		$plugin_path = $this->resolvePluginPath();
		if ( ! $plugin_path || ! file_exists( $plugin_path ) ) {
			$this->headerError = __( 'Plugin file not found.', 'github-updater' );
			return;
		}

		$plugin_data = get_file_data(
			$plugin_path,
			array(
				'PluginURI' => 'Plugin URI',
				'Version'   => 'Version',
				'UpdateURI' => 'Update URI',
			)
		);

		$plugin_uri = $plugin_data['PluginURI'] ?? '';
		$update_uri = $plugin_data['UpdateURI'] ?? '';
		$version    = $plugin_data['Version'] ?? '';

		if ( ! $update_uri || ! $version ) {
			$this->headerError = __( 'Missing required header fields: Version and/or Update URI.', 'github-updater' );
			return;
		}

		$github = $this->parseGitHubUrl( $update_uri );
		if ( ! $github ) {
			$this->headerError = __( 'Update URI must be a valid https://github.com/<owner>/<repo> URL.', 'github-updater' );
			return;
		}

		$this->gitHubUrl  = $github['url'];
		$this->gitHubPath = $github['path'];
		$this->gitHubOrg  = $github['org'];
		$this->gitHubRepo = $github['repo'];

		// Build the plugin file path relative to the plugins directory.
		$this->pluginFile = $this->resolvePluginFile( $plugin_path );
		if ( ! $this->pluginFile ) {
			$this->headerError = __( 'Could not determine plugin file path.', 'github-updater' );
			return;
		}

		$parts = explode( '/', $this->pluginFile );
		if ( count( $parts ) < 2 ) {
			$this->headerError = __( 'Plugin must be inside a directory.', 'github-updater' );
			return;
		}

		$this->pluginDir      = $parts[0];
		$this->pluginFilename = $parts[ count( $parts ) - 1 ];
		$this->pluginSlug     = sprintf( '%s-%s', $this->gitHubOrg, $this->gitHubRepo );
		$this->pluginUrl      = $plugin_uri;
		$this->pluginVersion  = $version;
		$this->headerValid    = true;
	}

	/**
	 * Resolve the absolute path to the plugin file.
	 *
	 * @return string Absolute path or empty string on failure.
	 */
	private function resolvePluginPath(): string {
		if ( ! $this->file ) {
			return '';
		}

		// Absolute path.
		if ( path_is_absolute( $this->file ) ) {
			return $this->file;
		}

		// Relative path: prepend the plugins directory.
		return trailingslashit( WP_PLUGIN_DIR ) . ltrim( $this->file, '/' );
	}

	/**
	 * Resolve the plugin file path relative to the plugins directory.
	 *
	 * Uses plugin_basename() so that symlinked plugins work correctly.
	 *
	 * @param string $plugin_path Absolute path to the plugin file.
	 * @return string Relative plugin file path or empty string on failure.
	 */
	private function resolvePluginFile( string $plugin_path ): string {
		$basename = plugin_basename( $plugin_path );
		if ( $basename && $basename !== $plugin_path ) {
			return $basename;
		}

		// Fallback for relative paths passed to the constructor.
		$relative = str_replace( trailingslashit( WP_PLUGIN_DIR ), '', $plugin_path );
		if ( $relative !== $plugin_path ) {
			return $relative;
		}

		// If the constructor received a relative path, use it directly.
		if ( ! path_is_absolute( $this->file ) ) {
			return ltrim( $this->file, '/' );
		}

		return '';
	}

	/**
	 * Parse a GitHub URL into its components.
	 *
	 * Accepts only https://github.com/<owner>/<repo>, optionally with a
	 * trailing slash or .git suffix.
	 *
	 * @param string $url URL to parse.
	 * @return array|null Array with url, path, org, repo keys or null on failure.
	 */
	private function parseGitHubUrl( string $url ): ?array {
		$url = trim( $url );

		if ( ! preg_match( '#^https://github\.com/([^/]+)/([^/]+?)(?:\.git)?/?$#', $url, $matches ) ) {
			return null;
		}

		$org  = $matches[1];
		$repo = $matches[2];

		if ( ! $org || ! $repo ) {
			return null;
		}

		return array(
			'url'  => sprintf( 'https://github.com/%s/%s', $org, $repo ),
			'path' => sprintf( '%s/%s', $org, $repo ),
			'org'  => $org,
			'repo' => $repo,
		);
	}

	/**************************************************************************/

	/**
	 * Get remote plugin file contents from GitHub.
	 *
	 * @param string $filename File name within the repository.
	 * @return string File contents or empty string on failure.
	 */
	private function getRemotePluginFileContents( string $filename ): string {
		$url = sprintf(
			'https://raw.githubusercontent.com/%s/%s/%s',
			$this->gitHubPath,
			$this->gitHubBranch,
			$filename
		);

		$response = wp_remote_get( $url );
		if ( is_wp_error( $response ) ) {
			$this->log( 'Failed to fetch remote file: ' . $response->get_error_message() );
			return '';
		}

		$status = wp_remote_retrieve_response_code( $response );
		if ( 200 !== $status ) {
			$this->log( sprintf( 'Remote file returned HTTP %d.', $status ) );
			return '';
		}

		return wp_remote_retrieve_body( $response );
	}

	/**
	 * Build the release zip URL from the Update URI.
	 *
	 * @param string $version Version number.
	 * @return string Zip URL.
	 */
	private function getRemotePluginZipFile( string $version ): string {
		return sprintf(
			'%s/releases/download/v%s/%s.%s.zip',
			$this->gitHubUrl,
			$version,
			$this->gitHubRepo,
			$version
		);
	}

	/**
	 * Check whether the remote release zip exists.
	 *
	 * Sends a single HEAD request without following redirects.
	 * A 200 or 302 response means the file exists.
	 *
	 * @param string $url Zip URL.
	 * @return bool Whether the zip exists.
	 */
	private function remoteZipExists( string $url ): bool {
		$response = wp_remote_head(
			$url,
			array( 'redirection' => 0 )
		);

		if ( is_wp_error( $response ) ) {
			$this->log( 'HEAD request failed: ' . $response->get_error_message() );
			return false;
		}

		$status = wp_remote_retrieve_response_code( $response );
		return in_array( $status, array( 200, 302 ), true );
	}

	/**************************************************************************/

	/**
	 * Move a directory, with fallbacks for older WordPress versions.
	 *
	 * Uses move_dir() when available (WordPress 6.2+), then
	 * WP_Filesystem->move(), then copy_dir() followed by deleting the source.
	 *
	 * @param string $from Source directory.
	 * @param string $to   Destination directory.
	 * @return true|WP_Error True on success, WP_Error on failure.
	 */
	private function moveDirectory( string $from, string $to ) {
		if ( ! is_dir( $from ) ) {
			return new \WP_Error(
				'github_updater_move_failed',
				sprintf( 'Source directory %s does not exist.', $from )
			);
		}

		// WordPress 6.2+.
		if ( function_exists( 'move_dir' ) ) {
			$result = move_dir( $from, $to );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			if ( $result ) {
				return true;
			}
		}

		// Fallback: WP_Filesystem.
		global $wp_filesystem;
		if ( ! $wp_filesystem || ! is_object( $wp_filesystem ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
			global $wp_filesystem;
		}

		if ( $wp_filesystem && $wp_filesystem->move( $from, $to ) ) {
			return true;
		}

		// Fallback: copy_dir() then delete the source.
		if ( function_exists( 'copy_dir' ) ) {
			$result = copy_dir( $from, $to );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			if ( $result ) {
				// Delete the source only after a successful copy.
				if ( $wp_filesystem ) {
					$wp_filesystem->delete( $from, true );
					return true;
				}
			}
		}

		return new \WP_Error(
			'github_updater_move_failed',
			sprintf( 'Could not move directory %s to %s.', $from, $to )
		);
	}

	/**************************************************************************/

	/**
	 * Get plugin icon URL if defined and the file exists.
	 *
	 * @return string Icon URL or empty string.
	 */
	private function getPluginIcon(): string {
		if ( ! $this->pluginIcon ) {
			return '';
		}

		return $this->getPluginFileUrl( $this->pluginIcon );
	}

	/**
	 * Get small plugin banner URL if defined and the file exists.
	 *
	 * @return string Banner URL or empty string.
	 */
	private function getPluginBannerSmall(): string {
		if ( ! $this->pluginBannerSmall ) {
			return '';
		}

		return $this->getPluginFileUrl( $this->pluginBannerSmall );
	}

	/**
	 * Get large plugin banner URL if defined and the file exists.
	 *
	 * @return string Banner URL or empty string.
	 */
	private function getPluginBannerLarge(): string {
		if ( ! $this->pluginBannerLarge ) {
			return '';
		}

		return $this->getPluginFileUrl( $this->pluginBannerLarge );
	}

	/**
	 * Get the URL for a file within the plugin directory if it exists.
	 *
	 * @param string $file Relative file path within the plugin directory.
	 * @return string File URL or empty string.
	 */
	private function getPluginFileUrl( string $file ): string {
		$relative = sprintf( '%s/%s', $this->pluginDir, $file );
		$absolute = trailingslashit( WP_PLUGIN_DIR ) . $relative;

		if ( ! file_exists( $absolute ) ) {
			return '';
		}

		return plugins_url( $relative );
	}

	/**
	 * Get the changelog HTML for the details modal.
	 *
	 * @return string Changelog HTML or empty string.
	 */
	private function getChangelog(): string {
		if ( ! $this->changelog ) {
			return '';
		}

		$contents = $this->getRemotePluginFileContents( $this->changelog );
		if ( ! $contents ) {
			return '<div class="notice notice-error notice-alt"><p><strong>ERROR:</strong> '
				. esc_html__( 'Changelog could not be retrieved from GitHub repository.', 'github-updater' )
				. '</p></div>';
		}

		return $this->convertMarkdownToHtml( $contents );
	}

	/**************************************************************************/

	/**
	 * Extract plugin header fields from file contents.
	 *
	 * Parses fields the same way as WordPress get_file_data(): each field
	 * is matched on its own line, so an empty field never takes the text
	 * of the next line.
	 *
	 * @param array  $fields   Associative array of field name => type.
	 * @param string $contents File contents.
	 * @return array Associative array of field name => value.
	 */
	private function extractPluginHeaderFields( array $fields, string $contents ): array {
		// Normalize line endings, like WordPress get_file_data().
		$contents = str_replace( array( "\r\n", "\r" ), "\n", $contents );

		$values = array();

		foreach ( $fields as $field => $type ) {
			$regex = '.+';
			if ( 'version' === $type ) {
				$regex = '\d+(?:\.\d+){0,3}(?:-[a-zA-Z0-9.]+)?';
			}

			// Match like WordPress get_file_data(): field at line start,
			// value captured to end of line only.
			if ( preg_match( '/^[ \t\/*#@]*' . preg_quote( $field, '/' ) . ':[ \t]*(' . $regex . ')[ \t]*$/mi', $contents, $matches ) ) {
				$values[ $field ] = trim( $matches[1] );
			} else {
				$values[ $field ] = '';
			}
		}

		return $values;
	}

	/**
	 * Check whether a version string has a suffix (e.g. -beta.1).
	 *
	 * @param string $version Version string.
	 * @return bool Whether the version has a suffix.
	 */
	private function hasVersionSuffix( string $version ): bool {
		return (bool) preg_match( '/^\d+(?:\.\d+){0,3}-/', $version );
	}

	/**
	 * Normalize the tested version.
	 *
	 * If the tested version has only two numbers (e.g. 7.2) and the site
	 * runs a three-number version (e.g. 7.2.1), use the site version.
	 *
	 * @param string $tested Tested up to version from the remote header.
	 * @return string Normalized tested version.
	 */
	private function normalizeTestedVersion( string $tested ): string {
		if ( ! $tested ) {
			return '';
		}

		global $wp_version;

		// If tested has only two numbers and the site version starts with
		// the same two numbers, use the full site version.
		if ( preg_match( '/^\d+\.\d+$/', $tested ) && $wp_version ) {
			if ( str_starts_with( $wp_version, $tested . '.' ) ) {
				return $wp_version;
			}
		}

		return $tested;
	}

	/**************************************************************************/

	/**
	 * Convert Markdown to HTML.
	 *
	 * All text is escaped first, then Markdown syntax is converted.
	 * Supports headers, lists (- and *), blockquotes, code blocks,
	 * horizontal lines, links (http and https only), bold, italic,
	 * and inline code. Asterisks inside inline code are not converted.
	 *
	 * @param string $markdown Markdown text.
	 * @return string HTML.
	 */
	private function convertMarkdownToHtml( string $markdown ): string {
		// Normalize all line endings to \n.
		$markdown = str_replace( array( "\r\n", "\r" ), "\n", $markdown );

		// Escape all text first.
		$markdown = esc_html( $markdown );

		$html  = array();
		$lines = explode( "\n", $markdown );
		$index = 0;
		$count = count( $lines );

		while ( $index < $count ) {
			$line = trim( $lines[ $index ] );

			if ( '' === $line ) {
				$index++;
				continue;
			}

			switch ( $this->getMarkdownBlockType( $line ) ) {
				case 'header':
					$html[] = $this->convertMarkdownHeader( $line );
					$index++;
					break;

				case 'hr':
					$html[] = '<hr>';
					$index++;
					break;

				case 'list':
					$list = $this->convertMarkdownList( $index, $lines );
					$html = array_merge( $html, $list );
					break;

				case 'blockquote':
					$html[] = $this->convertMarkdownBlockquote( $line );
					$index++;
					break;

				case 'code':
					$code = $this->convertMarkdownCode( $index, $lines );
					$html = array_merge( $html, $code );
					break;

				default:
					$html[] = '<p>' . $this->convertInlineMarkdown( $line ) . '</p>';
					$index++;
					break;
			}
		}

		return implode( "\n", $html );
	}

	/**
	 * Get the Markdown block type for a line.
	 *
	 * @param string $line Line of text.
	 * @return string Block type.
	 */
	private function getMarkdownBlockType( string $line ): string {
		return match ( true ) {
			str_starts_with( $line, '#' )        => 'header',
			$this->isMarkdownHr( $line )          => 'hr',
			$this->isMarkdownList( $line )        => 'list',
			str_starts_with( $line, '&gt;' )      => 'blockquote',
			str_starts_with( $line, '```' )       => 'code',
			default                                => 'paragraph',
		};
	}

	/**
	 * Whether a line is a Markdown horizontal rule.
	 *
	 * @param string $line Line of text.
	 * @return bool
	 */
	private function isMarkdownHr( string $line ): bool {
		return (bool) preg_match( '/^([-*_]\s*){3,}$/', $line );
	}

	/**
	 * Whether a line is a Markdown list item.
	 *
	 * @param string $line Line of text.
	 * @return bool
	 */
	private function isMarkdownList( string $line ): bool {
		return (bool) preg_match( '/^[-*]\s+/', $line );
	}

	/**
	 * Convert a Markdown header to HTML.
	 *
	 * @param string $line Line of text.
	 * @return string HTML.
	 */
	private function convertMarkdownHeader( string $line ): string {
		if ( preg_match( '/^(#{1,6})\s+(.+)$/', $line, $matches ) ) {
			$size = strlen( $matches[1] );
			return sprintf(
				'<h%d>%s</h%d>',
				$size,
				$this->convertInlineMarkdown( $matches[2] ),
				$size
			);
		}

		return '<p>' . $this->convertInlineMarkdown( $line ) . '</p>';
	}

	/**
	 * Convert a Markdown list to HTML.
	 *
	 * @param int   $index Current line index (modified by reference).
	 * @param array $lines All lines.
	 * @return array HTML lines.
	 */
	private function convertMarkdownList( int &$index, array $lines ): array {
		$html  = array( '<ul>' );
		$count = count( $lines );

		while ( $index < $count ) {
			$line = trim( $lines[ $index ] );
			if ( ! $this->isMarkdownList( $line ) ) {
				break;
			}

			$content = preg_replace( '/^[-*]\s+/', '', $line );
			$html[]  = '<li>' . $this->convertInlineMarkdown( $content ) . '</li>';
			$index++;
		}

		$html[] = '</ul>';
		return $html;
	}

	/**
	 * Convert a Markdown blockquote to HTML.
	 *
	 * @param string $line Line of text.
	 * @return string HTML.
	 */
	private function convertMarkdownBlockquote( string $line ): string {
		$content = preg_replace( '/^&gt;\s?/', '', $line );
		return '<blockquote>' . $this->convertInlineMarkdown( $content ) . '</blockquote>';
	}

	/**
	 * Convert a Markdown code block to HTML.
	 *
	 * @param int   $index Current line index (modified by reference).
	 * @param array $lines All lines.
	 * @return array HTML lines.
	 */
	private function convertMarkdownCode( int &$index, array $lines ): array {
		$html  = array();
		$count = count( $lines );

		// Opening fence.
		$first = trim( $lines[ $index ] );
		$lang  = trim( substr( $first, 3 ) );
		$html[] = $lang ? sprintf( '<pre class="lang-%s">', esc_attr( $lang ) ) : '<pre>';
		$index++;

		// Code contents.
		while ( $index < $count && ! str_starts_with( trim( $lines[ $index ] ), '```' ) ) {
			$html[] = $lines[ $index ];
			$index++;
		}

		// Skip closing fence.
		if ( $index < $count ) {
			$index++;
		}

		$html[] = '</pre>';
		return $html;
	}

	/**
	 * Convert inline Markdown to HTML.
	 *
	 * Handles inline code, bold, italic, and links. Asterisks inside
	 * inline code are not converted. Links are limited to http and https.
	 *
	 * @param string $line Line of text (already escaped).
	 * @return string HTML.
	 */
	private function convertInlineMarkdown( string $line ): string {
		// Extract inline code spans first and protect them from further
		// conversion by replacing them with placeholders.
		$code_spans = array();
		$line = preg_replace_callback(
			'/`([^`]+)`/',
			function ( $matches ) use ( &$code_spans ) {
				$code_spans[] = '<code>' . $matches[1] . '</code>';
				return "\x00" . ( count( $code_spans ) - 1 ) . "\x00";
			},
			$line
		);

		// Convert links: [text](https://example.com).
		// Only http and https URLs are allowed.
		$line = preg_replace_callback(
			'/\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/',
			function ( $matches ) {
				return sprintf(
					'<a href="%s">%s</a>',
					esc_url( $matches[2] ),
					$matches[1]
				);
			},
			$line
		);

		// Convert bold: **text**.
		$line = preg_replace( '/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $line );

		// Convert italic: *text*.
		$line = preg_replace( '/\*([^*]+)\*/', '<em>$1</em>', $line );

		// Restore inline code spans.
		$line = preg_replace_callback(
			'/\x00(\d+)\x00/',
			function ( $matches ) use ( $code_spans ) {
				return $code_spans[ (int) $matches[1] ];
			},
			$line
		);

		return $line;
	}

	/**************************************************************************/

	/**
	 * Log a message when the debugger is enabled.
	 *
	 * Never logs the access token or Authorization headers.
	 *
	 * @param string $message Message to log.
	 * @return void
	 */
	private function log( string $message ): void {
		if ( ! $this->enableDebugger || ! defined( 'WP_DEBUG' ) || ! WP_DEBUG || ! defined( 'WP_DEBUG_LOG' ) || ! WP_DEBUG_LOG ) {
			return;
		}

		// Never log the token or Authorization headers.
		if ( $this->gitHubAccessToken && str_contains( $message, $this->gitHubAccessToken ) ) {
			$message = str_replace( $this->gitHubAccessToken, '[REDACTED]', $message );
		}
		$message = preg_replace( '/Authorization[:\s]+Bearer\s+\S+/i', 'Authorization: Bearer [REDACTED]', $message );

		error_log( '[GitHubUpdater] ' . $message );
	}

	/**
	 * Log when a method starts running.
	 *
	 * @param string $method Method name.
	 * @param string $hook   Hook name.
	 * @return void
	 */
	private function logStart( string $method, string $hook = '' ): void {
		$message = $method . '() ';
		if ( $hook ) {
			$message = $hook . ' → ' . $message;
		}

		$this->log( $message );
		$this->log( str_repeat( '-', 50 ) );
	}

	/**
	 * Log a label and value.
	 *
	 * @param string $label Label.
	 * @param mixed  $value Value to log.
	 * @return void
	 */
	private function logValue( string $label, $value ): void {
		if ( ! is_string( $value ) ) {
			$value = var_export( $value, true );
		}

		$this->log( $label . ': ' . $value );
	}

	/**
	 * Log when a method finishes running.
	 *
	 * @param string $method Method name.
	 * @return void
	 */
	private function logFinish( string $method ): void {
		$this->log( '/ ' . $method . '()' );
		$this->log( '' );
	}
}
