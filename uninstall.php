<?php
/**
 * Deleting the plugin removes everything it kept, on every site of a network. The synth's account at
 * Stoin stays (credit, leads and conversations); remove it there from Your synth.
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

/** One site's settings, and the kept answers of this version and of those before 1.3.2. */
function stoin_synth_uninstall_site() {
    $options = get_option('stoin_synth', array());
    if (is_array($options) && !empty($options['site'])) {
        delete_transient('stoin_synth_app_' . md5((string) $options['site']));
        delete_transient('stoin_synth_llms_' . md5((string) $options['site']));
    }
    delete_option('stoin_synth');
}

if (is_multisite()) {
    foreach (get_sites(array('fields' => 'ids', 'number' => 0)) as $stoin_synth_site_id) {
        switch_to_blog($stoin_synth_site_id);
        stoin_synth_uninstall_site();
        restore_current_blog();
    }
} else {
    stoin_synth_uninstall_site();
}
