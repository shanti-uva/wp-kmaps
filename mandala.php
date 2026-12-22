<?php
/**
 * @wordpress-plugin
 * Plugin Name: Mandala React App
 * Description: Mandala React App embedded in a WordPress Page called /mandala
 * Version: 1.1.1
 * Requires at least: 5.2
 * Requires PHP: 7.2
 * Requires Plugins: mandala-proxy
 * Author: Gerard Ketuma, Than Grove
 * Domain Path: /languages
 */

require_once plugin_dir_path( __FILE__ ) . './includes/mandala-translate.php';
require_once plugin_dir_path( __FILE__ ) . './includes/mandala-newar.php';

    defined( 'ABSPATH' ) || exit;

final class Mandala {

	/**
	 * Mandala version.
	 *
	 * @var string
	 */
	public $version = '1.1.1';

	/**
	 * The single instance of the class.
	 *
	 * @var Mandala
	 * @since 2.1
	 */
	protected static $_instance = null;

    protected object $translator;
    protected object $newartrans;

	/**
	 * Main Mandala Instance.
	 *
	 * Ensures only one instance of Mandala is loaded or can be loaded.
	 *
	 * @return Mandala - Main instance.
	 */
	public static function getInstance() {
		if ( is_null( self::$_instance ) ) {
			self::$_instance = new self();
		}
		return self::$_instance;
	}

	/**
	 * Are Shortcodes Turned on for given page ID?
	 * Depends on Advanced Custom Fields and that a page field has been added called "use_short_codes"
	 * If ACF is not installed, always returns True.
	 *
	 * @param $pgid
	 *
	 * @return bool
	 */
	public static function shortcodesOn($pgid) {
		if (!function_exists('get_field')) {
			return true;
		}
		if ( is_int($pgid) ) {
			$use_shortcodes = get_field('use_short_codes', $pgid);
			if ($use_shortcodes == 0) {
				return false;
			}
		}
		return true;
	}


	/**
	 * Mandala Constructor.
	 */
	public function __construct() {
		$this->redirect_check();  // do before set up because it exits if redirect is triggered
		$this->setup();
		$this->add_shortcodes();
		$this->add_widgets();
		$this->add_filters();
        $this->add_endpoints();
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_styles' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_mandala_manifest' ) );
		$this->add_mandala();
	}

	private function redirect_check() {
		//error_log("request: " . $_SERVER['REQUEST_URI'] . ' : ' . $_SERVER['HTTP_REFERER']);
		if ($_SERVER['REQUEST_URI'] == '/mandala/') {
			$redir_url = (empty($_SERVER['HTTP_REFERER'])) ? '/' : $_SERVER['HTTP_REFERER'];
			error_log("Redirecting to: " . $redir_url);
			header("Location: $redir_url");
			exit(0);
		}
	}

	/**
	 * Define Mandala Constants and perform includes.
	 */
	private function setup() {
		define('MANDALA_HOME', plugin_dir_path(__FILE__) );
		define('MANDALA_APP_PATH', MANDALA_HOME . 'app/');
		define('MANDALA_ASSET_MANIFEST', MANDALA_APP_PATH . 'build/asset-manifest.json');
		// Written by Vite builds of the app; Create React App builds write the file above instead.
		define('MANDALA_VITE_MANIFEST', MANDALA_APP_PATH . 'build/.vite/manifest.json');
		define('MANDALA_INCLUDES', MANDALA_HOME . 'includes/');
		define('MANDALA_ADMIN', MANDALA_HOME . 'admin/');
		require_once(MANDALA_ADMIN . 'class-mandala-admin.php');  // Admin Class
		require_once(MANDALA_INCLUDES . 'class-mandala-widget.php'); // Widget Class
        $this->translator = new MandalaTranslate();
        $this->newartrans = new MandalaNewar();
        // Always set nocache for translation tool until stable
        add_action('template_redirect', 'nocache_headers');
	}

	/**
	 * Define Mandala short codes
	 */
	private function add_shortcodes() {
		// Add shortcode for mandalaroot div
		add_shortcode('mandalaroot', function () {
			$form = file_get_contents(MANDALA_INCLUDES . 'mandala-root.php');
			return $form;
		});

		//Add shortcode for basic search div
		add_shortcode('mandalaglobalsearch', function () {
			$form = file_get_contents(MANDALA_INCLUDES . 'global-search.php');
			return $form;
		});

		//Add shortcode for advanced search div
		add_shortcode('madvsearch', function () {
			$form = file_get_contents(MANDALA_INCLUDES . 'advanced-search.php');
			return $form;
		});

	}

	/**
	 * Add filters for Mandala
	 */
	private function add_filters() {
		add_filter( 'script_loader_tag', function ( $tag, $handle ) {
			if ( ! preg_match( '/^mandala-/', $handle ) ) {
				return $tag;
			}
			// Vite's entry is an ES module. Modules are deferred by default.
			if ( $handle === 'mandala-main' && file_exists( MANDALA_VITE_MANIFEST ) ) {
				$tag = preg_replace( '/(<script\b[^>]*?) type=([\'"])text\/javascript\2(?=[^>]* src=)/', '$1', $tag );
				return preg_replace( '/<script(?=[^>]* src=)/', '<script type="module" crossorigin', $tag );
			}
			return str_replace( ' src', ' async defer src', $tag );
		}, 10, 2 );


		// Add the page-custom (copy of Astra's page.php) template to template list
		add_filter('theme_page_templates', function ($templates) {
			$templates[plugin_dir_path(__FILE__) . 'templates/page-custom.php'] = 'Custom Mandala Page Template';
			return $templates;
		});

		// Add "mandala" body class so content hidden by default and doesn't flash if going directly to mandala content
		// Content revealed if there is no hash
		add_filter( 'body_class','add_mandala_class' );
		function add_mandala_class( $classes ) {
			$classes[] = 'mandala';
			$classes[] = 'devtest';
			return $classes;
		}
	}

	public function add_widgets() {
		add_action( 'widgets_init', array($this, 'add_widget_action') );
	}

	public function add_widget_action() {
		register_widget( 'mandala_widget' );
	}

    public function add_endpoints() {
        add_action( 'rest_api_init', function () {

            register_rest_route( 'mandala/v1', '/splittib', array(
                'methods' => 'GET',
                'callback' => array($this, 'split_tibetan'),
                'args' => array('tib'),
            ) );

            register_rest_route( 'mandala/v1', '/parsetib', array(
                'methods' => 'GET',
                'callback' => array($this, 'parse_tibetan'),
                'args' => array('tib'),
            ) );

            register_rest_route( 'mandala/v1', '/parsenewar', array(
                'methods' => 'GET',
                'callback' => array($this, 'parse_newar'),
                'args' => array('tib'),
            ) );
        } );
    }

    public function split_tibetan( WP_REST_Request $request ) {
        // Test string: བདེ་བར་གཤེགས་པའི་བསྟན་པ་ཐམས་ཅད་ཀྱི་སྙིང་པོ་
        $tib = isset($request['tib']) ? $request['tib'] : false;

        if ($tib && $this->translator) {
            $tdata = $this->translator->split($tib);
        }
        $packet = array(
            'tib' => $tib,
            'phrases' => $tdata
        );
        return $packet;
    }

    /**
     * An api function for parsing and translating tibetan
     * Takes a phrase of Tibetan (converts wylie to unicode if necessary) and breaks into syllables
     * @param WP_REST_Request $request
     * @return array|void
     */
    public function parse_tibetan( WP_REST_Request $request ) {
        // Test string: བདེ་བར་གཤེགས་པའི་བསྟན་པ་ཐམས་ཅད་ཀྱི་སྙིང་པོ་
        if (!$this->translator) { return; }
        $tib = false;
        if (isset($request['tib'])) {
            $tib = $request['tib'];
        }
        $done = '';
        if (isset($request['done'])) {
            $done = $request['done'];
        }

        $tdata = $this->translator->parse($tib, $done);
        if ($tdata) {
            return $tdata;
        } else {
            $debug_out = array(
                'status' => 'failure to parse Tibetan',
                'tib' => $tib,
                'translator' => (!empty($this->translator)) ? 'yes': 'no',
                'request' => $request,
            );

            return $debug_out;
        }
    }

    public function parse_newar( WP_REST_Request $request ) {
        if (!$this->newartrans) { return; }
        $newar = false;
        if (isset($request['newar'])) {
            $newar = $request['newar'];
        }
        $done = '';
        if (isset($request['done'])) {
            $done = $request['done'];
        }

        // $queryparams = $request->get_query_params();
        // return json_encode($queryparams);

        $retfunc = (isset($request['json_wrf'])) ? $request['json_wrf'] : false;

        $tdata = $this->newartrans->parse($newar, $done);
        if ($tdata) {
            if ($retfunc) {
                $tdata = json_encode($tdata);
                return "$retfunc($tdata)";
            }
            return $tdata;
        } else {
            $debug_out = array(
                'status' => 'failure to parse Newar',
                'tib' => $newar,
                'translator' => (!empty($this->newartrans)) ? 'yes': 'no',
                'request' => $request,
            );

            return $debug_out;
        }
    }

	/**
	 * Define Mandala enqueue_scripts.
	 */
	public function enqueue_scripts() {
		if (!is_admin()) {
			wp_enqueue_script( 'googlemaps', esc_url_raw( 'https://maps.googleapis.com/maps/api/js?v=3&key=AIzaSyAXpnXkPS39-Bo5ovHQWvyIk6eMgcvc1q4&amp;sensor=false' ), array(), null );
			wp_enqueue_script( 'jquery-resizable', plugins_url( "public/js/jquery-resizable.min.js", __FILE__ ), array( 'jquery' ), '1.0', true );
			wp_enqueue_script( 'mandala-js', plugins_url( "public/js/mandala.js", __FILE__ ), array( 'jquery' ), '1.0', true );

            // Add mandala_wp to window object
            // window.mandala_wp contains settings for mandala (hash_exceptions, sidebar_state)
            $options = get_option( 'mandala_plugin_options' );
            // error_log('mandala options: ' . json_encode($options));
            $hash_exceptions = !empty($options['hash_exceptions']) ? $options['hash_exceptions'] : '';
            $hash_exceptions = explode("\n", $hash_exceptions);
            $hash_exceptions = array_map(function($item) { return trim($item); }, $hash_exceptions);
            $pagePath = parse_url( $_SERVER['REQUEST_URI'] );
            $pathFilter = (bool)$options['path_filter'];
            $msettings = array(
                'hash_exceptions' => $hash_exceptions,
                'sidebar_state' => $options['default_sidebar'] * 1,
                'initial_path' => $pagePath['path'],
                'path_filter' => $pathFilter,
            );
            // error_log('window.mandala_wp: ' . json_encode($msettings));
            $mandala_settings = 'window.mandala_wp = ' . json_encode($msettings) . ';';
            wp_add_inline_script( 'mandala-js', $mandala_settings);
		}
	}

	/**
	 * Define Mandala enqueue_styles.
	 */
	public function enqueue_styles() {
		if (!is_admin()) {
			wp_enqueue_style( 'mandala-googlefonts', esc_url_raw( 'https://fonts.googleapis.com/css?family=EB+Garamond:400,400i,500,700|Open+Sans:400,400i,600&subset=cyrillic,cyrillic-ext,greek,greek-ext,latin-ext' ), array(), null );
			wp_enqueue_style( 'fontawesome-main', esc_url_raw( 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.14.0/css/fontawesome.min.css' ), array(), null );
			wp_enqueue_style( 'fontawesome-solid', esc_url_raw( 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.14.0/css/solid.min.css' ), array(), null );
			wp_enqueue_style( 'bootstrap-main', esc_url_raw( 'https://stackpath.bootstrapcdn.com/bootstrap/4.3.1/css/bootstrap.min.css' ), array(), null );
			wp_enqueue_style( 'mandala-css', plugins_url( "public/css/mandala.css", __FILE__ ), array(), "1.0", "all" );
		}
	}

	/**
	 * Define Mandala enqueue_mandala_manifest.
	 * Enqueues the scripts and styles used for the Mandala app
	 */
	public function enqueue_mandala_manifest() {
		if (!is_admin()) {
			if (file_exists(MANDALA_VITE_MANIFEST)) {
				$this->enqueue_vite_manifest();
				return;
			}

			$asset_manifest_raw = file_get_contents(MANDALA_ASSET_MANIFEST);
			// error_log($asset_manifest_raw);
			$asset_manifest = json_decode($asset_manifest_raw, true)['files'];
            $manifest_version = filemtime(MANDALA_ASSET_MANIFEST);
            //error_log("manifest version: $manifest_version");

			if (isset($asset_manifest['main.css'])) {
				wp_enqueue_style('mandala', get_site_url() . $asset_manifest['main.css'], array(), $manifest_version);
			}

			wp_enqueue_script('mandala-runtime', get_site_url() . $asset_manifest['runtime-main.js'], array('wp-element'), $manifest_version, true);
			wp_enqueue_script('mandala-main', get_site_url() . $asset_manifest['main.js'], array('mandala-runtime'), $manifest_version, true);


            foreach ($asset_manifest as $key => $value) {
				if (preg_match('@static/js/(.*)\.chunk\.js@', $key, $matches)) {
					if ($matches && is_array($matches) && count($matches) === 2) {
						$name = 'mandala-' . preg_replace('/[^A-Za-z0-9]/', '-', $matches[1]);
						wp_enqueue_script($name, get_site_url() . $value, array('mandala-main'), $manifest_version, true);
					}
				}

				if (preg_match('@static/css/(.*)\.chunk\.css@', $key, $matches)) {
					if ($matches && is_array($matches) && count($matches) === 2) {
						$name = 'mandala-' . preg_replace('/[^A-Za-z0-9]/', '-', $matches[1]);
						wp_enqueue_style($name, get_site_url() . $value, array('mandala'), $manifest_version);
					}
				}
			}
		}
	}

	/**
	 * Enqueues the app from a Vite build: the entry script plus all of the app's CSS. The
	 * entry loads the other scripts itself.
	 *
	 * All CSS is loaded up front, as with Create React App builds, because some pages use
	 * styles that belong to another page's chunk (Terms uses SubjectsInfo's). When the app
	 * loads a chunk it also adds that chunk's CSS again, after the theme's, and some styles
	 * need that to win over the theme. Vite skips CSS whose exact URL is already on the page,
	 * so the "?ver=" on the CSS is what lets the second load happen.
	 *
	 * The entry's own files must not have a "?ver=". Its CSS includes Bootstrap's resets, which
	 * would undo the theme's styles if loaded again. Its script would run twice, because other
	 * chunks import it by its plain URL. File names already contain a content hash.
	 */
	private function enqueue_vite_manifest() {
		$manifest = json_decode(file_get_contents(MANDALA_VITE_MANIFEST), true);
		if (!is_array($manifest)) {
			error_log('Mandala: could not read ' . MANDALA_VITE_MANIFEST);
			return;
		}

		$entry_key = null;
		foreach ($manifest as $key => $chunk) {
			if (!empty($chunk['isEntry'])) {
				$entry_key = $key;
				break;
			}
		}
		if ($entry_key === null) {
			error_log('Mandala: no entry found in ' . MANDALA_VITE_MANIFEST);
			return;
		}

		// Static imports first, then the chunk itself, then the chunks it loads on demand.
		$css = array();
		$seen = array();
		$collect = function ($key) use (&$collect, &$css, &$seen, $manifest) {
			if (isset($seen[$key]) || !isset($manifest[$key])) {
				return;
			}
			$seen[$key] = true;
			foreach ($manifest[$key]['imports'] ?? array() as $import) {
				$collect($import);
			}
			foreach ($manifest[$key]['css'] ?? array() as $file) {
				$css[$file] = true;
			}
			foreach ($manifest[$key]['dynamicImports'] ?? array() as $import) {
				$collect($import);
			}
		};
		// The sidebar's CSS goes right after the entry's: the page CSS overrides parts of it.
		foreach (array($entry_key, 'src/main/RightSideBar.js') as $key) {
			foreach ($manifest[$key]['css'] ?? array() as $file) {
				$css[$file] = true;
			}
		}
		$collect($entry_key);

		$base_url = plugins_url('app/build/', __FILE__);
		$version = filemtime(MANDALA_VITE_MANIFEST);
		$handle = 'mandala';
		$deps = array();
		$entry_css = $manifest[$entry_key]['css'] ?? array();
		foreach (array_keys($css) as $i => $file) {
			$name = $i === 0 ? $handle : $handle . '-' . $i;
			$file_version = in_array($file, $entry_css, true) ? null : $version;
			wp_enqueue_style($name, $base_url . $file, $deps, $file_version);
			$deps = array($name);
		}

		wp_enqueue_script('mandala-main', $base_url . $manifest[$entry_key]['file'], array(), null, true);
	}

	/**
	 * Function to add actions to the theme hooks named in the admin settings page
	 * The actions defined below insert the shortcodes for mandala root, global search, and advanced search
	 * This allows admins to determine on a site wide basis where to put mandala content=
	 */
	public function add_mandala()
	{
		// Add using the hook defined in settings
		$options = get_option( 'mandala_plugin_options' );

		// Do not add hook actions if checkbox is not checked so just return
		if (empty($options['automatic_insert'])) {
			error_log("Automatic insert disabled!");
			return;
		}

		if (!empty($options['main_hook_name'])) {
			add_action($options['main_hook_name'], array($this, 'add_mandala_root'));
		}

		if (!empty($options['search_hook_name'])) {
			add_action($options['search_hook_name'], array($this, 'add_search'));
		}

		if (!empty($options['advanced_search_hook_name'])) {
			add_action($options['advanced_search_hook_name'], array($this, 'add_advanced_search'));
		}

        // Add ACF when it's a post
        add_action('wp', function() {
            // Only run if we are on the front end
            if ( ! is_admin() ) {
                if (is_page()) {
                    $post_id = get_queried_object_id();
                    $custom_kmaps = get_field('custom_kmap_trees', $post_id); // need to add to Mandala ACF group
                    // wp_add_inline_script('mandala-main', 'console.log("React app loaded! And it‘s a page");');
                    if ($custom_kmaps) {
                        $tempparts = explode(',', $custom_kmaps);
                        $treedata = array();
                        foreach ($tempparts as $k) {
                            list($key, $value) = explode(':', $k);
                            $treedata[$key] = trim($value);
                        }
                        wp_localize_script('mandala-main', 'treedata', $treedata);
                    }
                }
            }
        });
        /*
       */
	}

	// Add Functions called from the add actions in add_mandala()

	/**
	 * Adds Shortcode for mandala root (<div id="mandala-root"></div>)
	 */
	public function add_mandala_root() {
		// error_log("In add mandala root");
		$page_id = get_queried_object_id();
		if (Mandala::shortcodesOn($page_id)) {
			echo do_shortcode( '[mandalaroot]' );
		}
	}

	/**
	 * Adds Shortcode for global search
	 */
	public function add_search() {
		$page_id = get_queried_object_id();
		if (Mandala::shortcodesOn($page_id)) {
			echo do_shortcode( '[mandalaglobalsearch]' );
		}
	}

	/**
	 * Adds Shortcode for advanced search
	 */
	public function add_advanced_search() {
		$page_id = get_queried_object_id();
		if (Mandala::shortcodesOn($page_id)) {
			echo do_shortcode( '[madvsearch]' );
		}
	}

	/**
	 * For Removing unwanted hook actions if they happen to accord
	 * Not called here, just from command line
	 * @param $hookname
	 * @param $callback
	 */
	public function remove_action($hookname, $callback) {
		remove_action($hookname, array($this, $callback));
	}

}


// Instantiate our class
$Mandala = Mandala::getInstance();