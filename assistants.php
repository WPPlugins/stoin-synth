<?php
/**
 * This site's app for chat assistants (an MCP server), at the site's own /mcp, and /llms.txt, which
 * names it. Both only on Stoin plans that include it; otherwise WordPress answers as usual.
 *
 * It is public and read-only: anyone's assistant may look things up, as anyone may read the site.
 * Nothing that arrives is passed on. WordPress's REST API parses the request; from it the plugin
 * picks a known method, a known tool and that tool's one line of text, cleans the line, and writes
 * a request of its own to Stoin. The answer is likewise rebuilt from the few fields it needs.
 */

if (!defined('ABSPATH')) {
    exit;
}

const STOIN_SYNTH_MCP_ROUTE = '/stoin-synth/v1/mcp';
const STOIN_SYNTH_MCP_VERSIONS = array('2025-11-25', '2025-06-18', '2025-03-26', '2024-11-05');
const STOIN_SYNTH_MCP_TEXT = 500;       // the longest question passed to a tool
const STOIN_SYNTH_MCP_ANSWER = 500000;  // the longest answer read from Stoin, in bytes

/** The tools there are, each with the one argument it takes ('' for none). */
function stoin_synth_mcp_tools() {
    return array(
        'about_business' => '',
        'search_site'    => 'query',
        'read_page'      => 'page',
        'live_lookup'    => 'question',
    );
}

/** This site's app for chat assistants at Stoin. */
function stoin_synth_app_url($page = '') {
    $options = stoin_synth_options();
    return STOIN_SYNTH_APP . '/mcp/' . rawurlencode((string) ($options['site'] ?? '')) . $page;
}

/** The address to give an assistant: /mcp, or the REST address on a site with plain permalinks,
 * where the web server may never hand /mcp to WordPress. */
function stoin_synth_mcp_address() {
    return get_option('permalink_structure') ? home_url('/mcp') : rest_url('stoin-synth/v1/mcp');
}

/** The name the plan's answer is kept under. */
function stoin_synth_app_key() {
    $options = stoin_synth_options();
    return 'stoin_synth_app_' . md5((string) ($options['site'] ?? ''));
}

/** Whether the site's Stoin plan includes the app. Asked only when it matters, and kept for an hour
 * (five minutes when Stoin couldn't say). Only the status code is used, and only yes or no is kept. */
function stoin_synth_has_app() {
    $options = stoin_synth_options();
    if (empty($options['site'])) {
        return false;
    }
    $kept = get_transient(stoin_synth_app_key());
    if ($kept === 'yes' || $kept === 'no') {
        return $kept === 'yes';
    }
    $status = (int) wp_remote_retrieve_response_code(wp_remote_get(stoin_synth_app_url('/llms.txt'), array('timeout' => 5, 'limit_response_size' => 1024)));
    $has = $status === 200;
    set_transient(stoin_synth_app_key(), $has ? 'yes' : 'no', $has || $status === 404 ? HOUR_IN_SECONDS : 5 * MINUTE_IN_SECONDS);
    return $has;
}

/** /mcp is a short address for the REST route below; /llms.txt is written here. */
add_action('parse_request', function ($wp) {
    $uri = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])) : '';
    $path = (string) wp_parse_url($uri, PHP_URL_PATH);
    $base = rtrim((string) wp_parse_url(home_url('/'), PHP_URL_PATH), '/');
    if ($base !== '' && strpos($path, $base . '/') !== 0) {
        return;
    }
    $path = rtrim(substr($path, strlen($base)), '/');
    if (($path !== '/mcp' && $path !== '/llms.txt') || !stoin_synth_has_app()) {
        return;
    }
    if ($path === '/llms.txt') {
        stoin_synth_llms();
    }
    $accept = isset($_SERVER['HTTP_ACCEPT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_ACCEPT'])) : '';
    $method = isset($_SERVER['REQUEST_METHOD']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'])) : 'GET';
    if ($method === 'GET' && strpos($accept, 'text/html') !== false) {
        wp_safe_redirect(home_url('/llms.txt')); // a person: the page that says how to add it
        exit;
    }
    $wp->query_vars['rest_route'] = STOIN_SYNTH_MCP_ROUTE;
}, 1);

/** /llms.txt: this site's name and tagline, and where its app for assistants is. */
function stoin_synth_llms() {
    status_header(200);
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    // WordPress keeps names with their HTML entities (Joe&#039;s); this is a text file.
    echo '# ' . wp_kses(wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES), array()) . "\n\n";
    if (get_bloginfo('description') !== '') {
        echo '> ' . wp_kses(wp_specialchars_decode(get_bloginfo('description'), ENT_QUOTES), array()) . "\n\n";
    }
    echo '- [Website](' . esc_url(home_url('/')) . ")\n";
    if (function_exists('get_sitemap_url') && get_sitemap_url('index')) {
        echo '- [Every page](' . esc_url(get_sitemap_url('index')) . ")\n";
    }
    echo "\n## For chat assistants\n\n";
    echo '- [MCP server](' . esc_url(stoin_synth_mcp_address()) . "): search and read this website (streamable HTTP, no sign-in)\n";
    echo "- To add it in ChatGPT, Claude or another assistant: add a custom connector or MCP server with that address.\n";
    exit;
}

add_action('rest_api_init', function () {
    register_rest_route('stoin-synth/v1', '/mcp', array(
        array(
            'methods'             => 'POST',
            'permission_callback' => '__return_true', // public and read-only; see the top of this file
            'callback'            => 'stoin_synth_mcp',
            'args'                => array(
                'method' => array(
                    'required'          => true,
                    'validate_callback' => 'stoin_synth_mcp_valid_method',
                    'sanitize_callback' => 'sanitize_text_field',
                ),
                'id'     => array(
                    'validate_callback' => 'stoin_synth_mcp_valid_id',
                    'sanitize_callback' => 'stoin_synth_mcp_clean_id',
                ),
                'params' => array(
                    'default'           => array(),
                    'validate_callback' => 'stoin_synth_mcp_valid_params',
                    'sanitize_callback' => 'stoin_synth_mcp_clean_params',
                ),
            ),
        ),
        array(
            'methods'             => 'GET, DELETE',
            'permission_callback' => '__return_true', // only says that this address takes POSTs
            'callback'            => function () {
                return stoin_synth_mcp_error(null, -32000, 'Send MCP requests as POST.', 405);
            },
        ),
    ));
});

/** An assistant running in a web page sends these two headers as well. */
add_filter('rest_allowed_cors_headers', function ($headers) {
    return array_merge((array) $headers, array('Mcp-Session-Id', 'Mcp-Protocol-Version'));
});

function stoin_synth_mcp_valid_method($method) {
    return is_string($method) && preg_match('#^[A-Za-z/_]{1,60}\z#', $method) === 1;
}

/** The assistant's number for its question, given back with the answer and never sent to Stoin. */
function stoin_synth_mcp_valid_id($id) {
    return is_int($id) || (is_string($id) && preg_match('/^[A-Za-z0-9._:-]{1,100}\z/', $id) === 1);
}

function stoin_synth_mcp_clean_id($id) {
    return is_int($id) ? $id : sanitize_text_field($id);
}

function stoin_synth_mcp_valid_params($params) {
    return is_array($params);
}

/** Of everything in a request's params, only these three: the protocol's version, the tool's name
 * and the tool's one line of text. All other keys and values are dropped here. */
function stoin_synth_mcp_clean_params($params) {
    $params = is_array($params) ? $params : array();
    $clean = array('version' => '', 'tool' => '', 'text' => '');
    if (isset($params['protocolVersion']) && in_array($params['protocolVersion'], STOIN_SYNTH_MCP_VERSIONS, true)) {
        $clean['version'] = $params['protocolVersion'];
    }
    $tools = stoin_synth_mcp_tools();
    if (isset($params['name']) && is_string($params['name']) && isset($tools[$params['name']])) {
        $clean['tool'] = $params['name'];
        $argument = $tools[$params['name']];
        if ($argument !== '' && isset($params['arguments'][$argument]) && is_string($params['arguments'][$argument])) {
            $text = $params['arguments'][$argument];
            // A page's address may be written with %C3%A9 and the like, which cleaning would drop.
            $text = sanitize_text_field($argument === 'page' ? rawurldecode($text) : $text);
            $clean['text'] = function_exists('mb_substr') ? mb_substr($text, 0, STOIN_SYNTH_MCP_TEXT) : substr($text, 0, STOIN_SYNTH_MCP_TEXT);
        }
    }
    return $clean;
}

/** Answers one MCP request. */
function stoin_synth_mcp(WP_REST_Request $request) {
    if (!stoin_synth_has_app()) {
        return stoin_synth_mcp_error(null, -32001, 'This website has no app for chat assistants.', 404);
    }
    $method = $request->get_param('method');
    $id = $request->get_param('id');
    $params = $request->get_param('params');
    if ($id === null) { // a notice, such as "initialized": nothing to answer
        return new WP_REST_Response(null, 202);
    }
    if ($method === 'ping') {
        return stoin_synth_mcp_result($id, new stdClass());
    }
    if ($method === 'initialize') {
        $answer = stoin_synth_mcp_ask('initialize', array(
            'protocolVersion' => $params['version'] !== '' ? $params['version'] : STOIN_SYNTH_MCP_VERSIONS[1],
            'capabilities'    => new stdClass(),
            'clientInfo'      => array('name' => 'stoin-synth-wordpress', 'version' => STOIN_SYNTH_VERSION),
        ));
        if ($answer === null) {
            return stoin_synth_mcp_error($id, -32603, 'Briefly unavailable.', 502);
        }
        return stoin_synth_mcp_result($id, array(
            'protocolVersion' => $params['version'] !== '' ? $params['version'] : STOIN_SYNTH_MCP_VERSIONS[1],
            'capabilities'    => array('tools' => array('listChanged' => false)),
            'serverInfo'      => array(
                'name'    => sanitize_title(get_bloginfo('name'), 'site'),
                'title'   => wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES),
                'version' => STOIN_SYNTH_VERSION,
            ),
            'instructions'    => stoin_synth_mcp_text($answer['instructions'] ?? ''),
        ));
    }
    if ($method === 'tools/list') {
        $answer = stoin_synth_mcp_ask('tools/list', new stdClass());
        if ($answer === null) {
            return stoin_synth_mcp_error($id, -32603, 'Briefly unavailable.', 502);
        }
        return stoin_synth_mcp_result($id, array('tools' => stoin_synth_mcp_tool_list($answer['tools'] ?? array())));
    }
    if ($method === 'tools/call') {
        if ($params['tool'] === '') {
            return stoin_synth_mcp_error($id, -32602, 'Unknown tool.');
        }
        $argument = stoin_synth_mcp_tools()[$params['tool']];
        $answer = stoin_synth_mcp_ask('tools/call', array(
            'name'      => $params['tool'],
            'arguments' => $argument === '' ? new stdClass() : array($argument => $params['text']),
        ));
        if ($answer === array()) { // the site's plan doesn't have this tool
            return stoin_synth_mcp_error($id, -32602, 'Unknown tool.');
        }
        if ($answer === null) {
            return stoin_synth_mcp_error($id, -32603, 'Briefly unavailable.', 502);
        }
        return stoin_synth_mcp_result($id, array(
            'content' => array(array('type' => 'text', 'text' => stoin_synth_mcp_text($answer['content'][0]['text'] ?? ''))),
            'isError' => !empty($answer['isError']),
        ));
    }
    return stoin_synth_mcp_error($id, -32601, 'Method not found.');
}

/** The tools Stoin offers for this site, in this plugin's own shape. */
function stoin_synth_mcp_tool_list($offered) {
    $known = stoin_synth_mcp_tools();
    $tools = array();
    foreach (is_array($offered) ? $offered : array() as $tool) {
        $name = is_array($tool) && isset($tool['name']) && is_string($tool['name']) ? $tool['name'] : '';
        if (!isset($known[$name])) {
            continue;
        }
        $schema = array('type' => 'object', 'properties' => new stdClass(), 'additionalProperties' => false);
        if ($known[$name] !== '') {
            $schema['properties'] = array($known[$name] => array('type' => 'string', 'maxLength' => STOIN_SYNTH_MCP_TEXT));
            $schema['required'] = array($known[$name]);
        }
        $title = stoin_synth_mcp_text($tool['title'] ?? $name);
        $tools[] = array(
            'name'        => $name,
            'title'       => $title,
            'description' => stoin_synth_mcp_text($tool['description'] ?? ''),
            'inputSchema' => $schema,
            'annotations' => array('title' => $title, 'readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false),
        );
    }
    return $tools;
}

/** Asks Stoin. $method and the keys of $params are always this plugin's own; the only words from
 * outside are the one cleaned line. Returns the answer's result, an empty array when Stoin refused
 * the request, or null when there is no answer. */
function stoin_synth_mcp_ask($method, $params) {
    $response = wp_remote_post(stoin_synth_app_url(), array(
        'timeout'             => 15,
        'limit_response_size' => STOIN_SYNTH_MCP_ANSWER,
        'headers'             => array('Content-Type' => 'application/json', 'Accept' => 'application/json'),
        'body'                => wp_json_encode(array('jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params)),
    ));
    if ((int) wp_remote_retrieve_response_code($response) !== 200) {
        return null;
    }
    $answer = json_decode(wp_remote_retrieve_body($response), true);
    if (is_array($answer) && isset($answer['error'])) {
        return array();
    }
    return is_array($answer) && isset($answer['result']) && is_array($answer['result']) ? $answer['result'] : null;
}

/** Plain text: valid UTF-8 without HTML tags. */
function stoin_synth_mcp_text($text) {
    return is_string($text) ? wp_strip_all_tags(wp_check_invalid_utf8($text, true)) : '';
}

function stoin_synth_mcp_result($id, $result) {
    return stoin_synth_mcp_response(array('jsonrpc' => '2.0', 'id' => $id, 'result' => $result), 200);
}

function stoin_synth_mcp_error($id, $code, $message, $status = 200) {
    return stoin_synth_mcp_response(array('jsonrpc' => '2.0', 'id' => $id, 'error' => array('code' => $code, 'message' => $message)), $status);
}

function stoin_synth_mcp_response(array $body, $status) {
    $response = new WP_REST_Response($body, $status);
    $response->header('Cache-Control', 'no-store');
    return $response;
}
