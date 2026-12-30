<?php
/**
 * Plugin Name:       Stoin Synth – Live Chat & Voice Assistant
 * Plugin URI:        https://stoin.ai/synths/
 * Description:       Puts a Stoin synth on your site: it answers your visitors by voice or chat from your own pages, and sends you their details when they want to be contacted. Pay as you go.
 * Version:           1.3.3
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Stoin
 * Author URI:        https://stoin.ai
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       stoin-synth
 *
 * How it works:
 * 1. Settings > Stoin Synth > Connect to Stoin makes a one-time code, kept in this site's options,
 *    and opens app.stoin.ai/connect/wordpress with it, this site's address and a return address.
 * 2. Stoin checks the site is yours: /wp-json/stoin-synth/v1/verify (or ?rest_route=...) shows a
 *    SHA-256 of the code, and Stoin compares it with the code the administrator's browser brought.
 *    The code itself is never shown, and it stops working after two hours or once connected.
 * 3. Stoin sets the synth up from the site's pages and sends the administrator back here with the
 *    site key.
 * 4. Every public page then loads Stoin's talk script with that key.
 * Or, from Stoin: the owner approves Stoin on WordPress's own "authorize an application" screen;
 * Stoin installs and switches on this plugin, gives it the site key through
 * /wp-json/stoin-synth/v1/settings (administrators only), then deletes the application password it
 * was given.
 * 5. On synth plans that include it, chat assistants can look things up at this site's own /mcp, and
 *    /llms.txt names it: see assistants.php.
 */

if (!defined('ABSPATH')) {
    exit;
}

const STOIN_SYNTH_APP = 'https://app.stoin.ai';
const STOIN_SYNTH_OPTION = 'stoin_synth';
const STOIN_SYNTH_VERSION = '1.3.3';
const STOIN_SYNTH_CODE_SECONDS = 2 * HOUR_IN_SECONDS; // how long a connect in progress stays open

require_once __DIR__ . '/assistants.php';

function stoin_synth_options() {
    $options = get_option(STOIN_SYNTH_OPTION, array());
    return is_array($options) ? $options : array();
}

/** One of Stoin's four standard synths; Lucy for anything else. */
function stoin_synth_name($name) {
    return in_array($name, array('Lucy', 'Lyra', 'Nexus', 'Anton'), true) ? $name : 'Lucy';
}

/** The site key as Stoin writes it: the domain, in lower case (sanitize_key would drop its dots). */
function stoin_synth_clean_site($site) {
    return is_string($site) ? strtolower(sanitize_text_field($site)) : '';
}

/** True for a site key: a domain such as shop.example. */
function stoin_synth_valid_site($site) {
    return preg_match('/^[a-z0-9][a-z0-9.-]{0,119}\z/', stoin_synth_clean_site($site)) === 1;
}

function stoin_synth_save(array $values) {
    if (isset($values['site']) && $values['site'] !== (stoin_synth_options()['site'] ?? '')) {
        delete_transient(stoin_synth_app_key()); // the last site key's kept answer; uninstall only knows the new key
    }
    update_option(STOIN_SYNTH_OPTION, array_merge(stoin_synth_options(), $values), true); // read on every page
}

/** The connect in progress (its state and code), or null when there is none or it is too old. */
function stoin_synth_pending() {
    $options = stoin_synth_options();
    if (empty($options['state']) || empty($options['verify']) || (int) ($options['until'] ?? 0) < time()) {
        return null;
    }
    return array('state' => (string) $options['state'], 'verify' => (string) $options['verify'], 'until' => (int) $options['until']);
}

/**
 * What Stoin reads to confirm this site is yours. Public on purpose: Stoin's server has no login
 * here. It shows only a SHA-256 of the one-time code (40 random characters), which can't be turned
 * back into the code, and nothing at all unless a connect is in progress. Connecting takes the code
 * itself, which only the administrator who pressed Connect has.
 */
add_action('rest_api_init', function () {
    register_rest_route('stoin-synth/v1', '/verify', array(
        'methods'             => 'GET',
        'permission_callback' => '__return_true',
        'callback'            => function () {
            $pending = stoin_synth_pending();
            $response = new WP_REST_Response(array('proof' => $pending ? hash('sha256', $pending['verify']) : ''), 200);
            $response->header('Cache-Control', 'no-store');
            return $response;
        },
    ));
});

/** Stoin sets the site key here when it installs the plugin for an administrator (see above). */
add_action('rest_api_init', function () {
    register_rest_route('stoin-synth/v1', '/settings', array(
        'methods'             => 'POST',
        'permission_callback' => function () {
            return current_user_can('manage_options');
        },
        'args'                => array(
            'site'  => array('type' => 'string', 'required' => true, 'sanitize_callback' => 'stoin_synth_clean_site', 'validate_callback' => 'stoin_synth_valid_site'),
            'synth' => array('type' => 'string', 'default' => 'Lucy'),
        ),
        'callback'            => function (WP_REST_Request $request) {
            stoin_synth_save(array(
                'site'   => $request->get_param('site'),
                'synth'  => stoin_synth_name($request->get_param('synth')),
                'state'  => '',
                'verify' => '',
                'until'  => 0,
            ));
            return new WP_REST_Response(array('ok' => true), 200);
        },
    ));
});

/** Sends the browser to a page at Stoin. */
function stoin_synth_go_to_stoin($url) {
    add_filter('allowed_redirect_hosts', function ($hosts) {
        $hosts[] = (string) wp_parse_url(STOIN_SYNTH_APP, PHP_URL_HOST);
        return $hosts;
    });
    wp_safe_redirect($url);
    exit;
}

/** Why this site can't be connected yet, in words for the settings page; '' when it can. */
function stoin_synth_cannot_connect() {
    if (wp_parse_url(home_url('/'), PHP_URL_SCHEME) !== 'https') {
        return __("Your site's address starts with http. A synth needs a secure address, so visitors' browsers let them talk to it. Switch your site to https, then come back here to connect.", 'stoin-synth');
    }
    $bare = function ($url) {
        return preg_replace('/^www\./', '', strtolower((string) wp_parse_url($url, PHP_URL_HOST)));
    };
    if ($bare(home_url('/')) !== $bare(admin_url())) {
        return __("Your site and its WordPress admin are at different addresses, so Connect can't bring you back here. Write to lucy@stoin.ai and we'll set the synth up with you.", 'stoin-synth');
    }
    return '';
}

add_action('admin_menu', function () {
    add_options_page('Stoin Synth', 'Stoin Synth', 'manage_options', 'stoin-synth', 'stoin_synth_page');
});

/** The settings page's buttons, and coming back from Stoin. */
add_action('admin_init', function () {
    // Only decides whether this is our page; everything below checks its own nonce.
    $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    if (!current_user_can('manage_options') || $page !== 'stoin-synth') {
        return;
    }
    // Back from Stoin: keep the site key if both the nonce and the state are the ones we sent.
    if (isset($_GET['stoin_site'], $_GET['state'], $_GET['stoin_nonce'])) {
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['stoin_nonce'])), 'stoin_synth_return')) {
            add_action('admin_notices', 'stoin_synth_not_finished');
            return;
        }
        $pending = stoin_synth_pending();
        $state = sanitize_text_field(wp_unslash($_GET['state']));
        $site = stoin_synth_clean_site(sanitize_text_field(wp_unslash($_GET['stoin_site'])));
        if ($pending && hash_equals($pending['state'], $state) && stoin_synth_valid_site($site)) {
            stoin_synth_save(array(
                'site'   => $site,
                'synth'  => stoin_synth_name(isset($_GET['stoin_synth']) ? sanitize_text_field(wp_unslash($_GET['stoin_synth'])) : ''),
                'state'  => '',
                'verify' => '',
                'until'  => 0,
            ));
        }
        wp_safe_redirect(admin_url('options-general.php?page=stoin-synth'));
        exit;
    }
    if (isset($_POST['stoin_synth_connect']) && check_admin_referer('stoin_synth_connect') && stoin_synth_cannot_connect() === '') {
        stoin_synth_go_to_stoin(stoin_synth_connect_url());
    }
    if (isset($_POST['stoin_synth_disconnect']) && check_admin_referer('stoin_synth_disconnect')) {
        delete_transient(stoin_synth_app_key());
        delete_option(STOIN_SYNTH_OPTION);
        wp_safe_redirect(admin_url('options-general.php?page=stoin-synth'));
        exit;
    }
});

/** On the settings page only, when coming back from Stoin couldn't be checked. */
function stoin_synth_not_finished() {
    echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__("Connecting didn't finish. Press Connect to Stoin again.", 'stoin-synth') . '</p></div>';
}

/** Connect was pressed: Stoin's connect page, with this connect's one-time code. */
function stoin_synth_connect_url() {
    // Pressing Connect in a second tab carries on the same connect, so the first tab still works. The
    // code's time isn't extended; with little of it left, a new one is made.
    $pending = stoin_synth_pending();
    if (!$pending || $pending['until'] < time() + 15 * MINUTE_IN_SECONDS) {
        $pending = array(
            'state'  => wp_generate_password(32, false, false),
            'verify' => wp_generate_password(40, false, false),
            'until'  => time() + STOIN_SYNTH_CODE_SECONDS,
        );
        stoin_synth_save($pending);
    }
    $return = add_query_arg('stoin_nonce', wp_create_nonce('stoin_synth_return'), admin_url('options-general.php?page=stoin-synth'));
    return add_query_arg(array(
        'site_url' => rawurlencode(home_url('/')),
        'return'   => rawurlencode($return),
        'state'    => $pending['state'],
        'verify'   => $pending['verify'],
        'name'     => rawurlencode(wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES)),
    ), STOIN_SYNTH_APP . '/connect/wordpress');
}

/** Settings > Stoin Synth. */
function stoin_synth_page() {
    if (!current_user_can('manage_options')) {
        return;
    }
    $options = stoin_synth_options();
    echo '<div class="wrap"><h1>Stoin Synth</h1>';
    if (!empty($options['site'])) {
        delete_transient(stoin_synth_app_key()); // a plan changed at Stoin counts from now
        /* translators: %s: the synth's name, such as Lucy */
        echo '<p>' . esc_html(sprintf(__('%s is on your site. Visitors can talk or type to it from every page.', 'stoin-synth'), $options['synth'] ?? 'Lucy')) . '</p>';
        echo '<p><a class="button button-primary" href="' . esc_url(STOIN_SYNTH_APP . '/home/synth') . '" target="_blank" rel="noopener">' . esc_html__('Synth, leads email and live face', 'stoin-synth') . '</a> ';
        echo '<a class="button" href="' . esc_url(STOIN_SYNTH_APP . '/home/billing') . '" target="_blank" rel="noopener">' . esc_html__('Credit and monthly limit', 'stoin-synth') . '</a> ';
        echo '<a class="button" href="' . esc_url(STOIN_SYNTH_APP . '/home/leads') . '" target="_blank" rel="noopener">' . esc_html__('Leads', 'stoin-synth') . '</a></p>';
        if (stoin_synth_has_app()) {
            echo '<p>' . esc_html__('Your address for chat assistants, to add in ChatGPT, Claude and others:', 'stoin-synth') . ' <code>' . esc_html(stoin_synth_mcp_address()) . '</code></p>';
        }
        echo '<form method="post">';
        wp_nonce_field('stoin_synth_disconnect');
        echo '<p><button class="button" name="stoin_synth_disconnect" value="1">' . esc_html__('Remove the synth from this site', 'stoin-synth') . '</button></p></form>';
    } else {
        echo '<p>' . esc_html__('A synth answers your visitors by voice or chat from your own pages, and sends you their details when they want to be contacted.', 'stoin-synth') . '</p>';
        echo '<p>' . esc_html__('Pay as you go: $0.25 a chat (by voice or typing), $1 a computer video chat with the live face (on unless you switch it off), or 50 cents a mobile video chat on a phone. You start with $10 free and set your own monthly limit. Stoin saves a card when you connect; nothing is charged unless you buy credit or a plan, or switch on automatic top-up.', 'stoin-synth') . '</p>';
        $problem = stoin_synth_cannot_connect();
        if ($problem !== '') {
            echo '<div class="notice notice-warning inline"><p>' . esc_html($problem) . '</p></div></div>';
            return;
        }
        echo '<form method="post">';
        wp_nonce_field('stoin_synth_connect');
        echo '<p><button class="button button-primary button-hero" name="stoin_synth_connect" value="1">' . esc_html__('Connect to Stoin', 'stoin-synth') . '</button></p></form>';
        echo '<p class="description">' . esc_html__("You'll sign in or make a free Stoin account, pick a synth, and come back here. Stoin reads your public pages to learn your business.", 'stoin-synth') . '</p>';
    }
    echo '</div>';
}

/** Every public page: Stoin's talk script with this site's key. */
add_action('wp_enqueue_scripts', function () {
    $options = stoin_synth_options();
    if (empty($options['site'])) {
        return;
    }
    wp_enqueue_script('stoin-synth', STOIN_SYNTH_APP . '/embed/talk.js', array(), STOIN_SYNTH_VERSION, array('in_footer' => true, 'strategy' => 'defer'));
});

add_filter('script_loader_tag', function ($tag, $handle) {
    if ($handle !== 'stoin-synth') {
        return $tag;
    }
    $options = stoin_synth_options();
    $attributes = ' data-site="' . esc_attr($options['site'] ?? '') . '" data-synth="' . esc_attr($options['synth'] ?? 'Lucy') . '" data-source="wordpress"';
    return str_replace(' src=', $attributes . ' src=', $tag);
}, 10, 2);
