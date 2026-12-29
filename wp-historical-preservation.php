<?php

/**
 * Plugin Name:             Historical Preservation Mode
 * Plugin URI:              https://github.com/Open-WP-Club/wp-historical-preservation-mode/
 * Description:             Disables saving functionality across WordPress admin for historical preservation.
 * Version:                 1.2.0
 * Author:                  Open WP Club
 * Author URI:              https://openwpclub.com
 * License:                 GPL-2.0 License
 * Requires at least:       6.8
 * Requires PHP:            8.2
 * Text Domain:             wp-historical-preservation
 * Tested up to:            7.1.4
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if (!defined('ABSPATH')) {
  exit;
}

// Settings page
add_action('admin_menu', function () {
  add_options_page(
    'Historical Preservation',
    'Historical Preservation',
    'manage_options',
    'historical-preservation',
    function () {
      if (!current_user_can('manage_options')) {
        return;
      }

      if (isset($_POST['historical_preservation_submit']) && check_admin_referer('historical_preservation_nonce')) {
        update_option('historical_preservation_enabled', isset($_POST['historical_preservation_enabled']));
        update_option('historical_preservation_keep_data', isset($_POST['historical_preservation_keep_data']) ? 'yes' : 'no');
        echo '<div class="notice notice-success"><p>Settings saved.</p></div>';
      }

      $is_enabled = get_option('historical_preservation_enabled', false);
?>
    <div class="wrap">
      <h1>Historical Preservation Mode</h1>
      <form method="post">
        <?php wp_nonce_field('historical_preservation_nonce'); ?>
        <table class="form-table">
          <tr>
            <th scope="row">Enable Preservation Mode</th>
            <td>
              <label>
                <input type="checkbox" name="historical_preservation_enabled"
                  <?php checked($is_enabled); ?>>
                Disable saving functionality across the site
              </label>
            </td>
          </tr>
          <tr>
            <th scope="row"><?php esc_html_e( 'Uninstall', 'wp-historical-preservation' ); ?></th>
            <td>
              <label>
                <input type="checkbox" name="historical_preservation_keep_data" value="yes" <?php checked( 'yes', get_option( 'historical_preservation_keep_data' ) ); ?> />
                <?php esc_html_e( 'Keep data when the plugin is deleted', 'wp-historical-preservation' ); ?>
              </label>
              <p class="description"><?php esc_html_e( 'When unticked, deleting the plugin from the Plugins screen also removes its settings and data.', 'wp-historical-preservation' ); ?></p>
            </td>
          </tr>
        </table>
        <?php submit_button('Save Changes', 'primary', 'historical_preservation_submit'); ?>
      </form>
    </div>
  <?php
    }
  );
});

// Only add protection if enabled
if (get_option('historical_preservation_enabled', false)) {
  // Add notice
  add_action('admin_notices', function () {
    echo '<div class="notice notice-warning">
            <p><strong>Historical Preservation Mode is active.</strong> Saving functionality is disabled. 
            <a href="' . esc_url(admin_url('options-general.php?page=historical-preservation')) . '">Manage Settings</a></p>
        </div>';
  });

  // Add JS to disable buttons and forms. Every admin <body> has the class
  // wp-core-ui, so only this plugin's own settings form is left alone.
  add_action('admin_footer', function () {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen check.
    if (isset($_GET['page']) && $_GET['page'] === 'historical-preservation') {
      return;
    }
  ?>
    <script>
      document.addEventListener('DOMContentLoaded', function() {
        var exempt = function(el) { return el.closest('#adminmenu, #wpadminbar, #screen-meta, #screen-meta-links, .search-box, form[method="get"], form:not([method])'); };

        // Disable all submit buttons, except search and filter forms
        document.querySelectorAll('input[type="submit"], button[type="submit"], .button-primary').forEach(function(button) {
          if (!exempt(button)) {
            button.disabled = true;
            button.classList.add('disabled');
          }
        });

        // Disable form submissions that change something (POST)
        document.querySelectorAll('form[method="post" i]').forEach(function(form) {
          if (!exempt(form)) {
            form.addEventListener('submit', function(e) {
              e.preventDefault();
              alert('Site is in historical preservation mode. Saving is disabled.');
            });
          }
        });

        // Disable quick edit links
        document.querySelectorAll('.editinline').forEach(function(link) {
          link.style.display = 'none';
        });

        // Disable TinyMCE if it exists
        if (typeof tinyMCE !== 'undefined') {
          tinyMCE.editors.forEach(function(editor) {
            editor.setMode('readonly');
          });
        }

        // Lock saving in the block editor
        if (window.wp && wp.data && wp.data.dispatch('core/editor')) {
          wp.data.dispatch('core/editor').lockPostSaving('historical-preservation');
          wp.data.dispatch('core/editor').lockPostAutosaving && wp.data.dispatch('core/editor').lockPostAutosaving('historical-preservation');
        }

        // Make the fields of POST forms read-only
        document.querySelectorAll('form[method="post" i] input[type="text"], form[method="post" i] textarea, form[method="post" i] select').forEach(function(input) {
          if (!exempt(input)) {
            input.readOnly = true;
          }
        });

        // Style disabled elements
        var style = document.createElement('style');
        style.textContent = 'button:disabled, input:disabled, .button.disabled { opacity: 0.6 !important; cursor: not-allowed !important; }';
        document.head.appendChild(style);
      });
    </script>
<?php
  });

  $historical_preservation_blocked = function () {
    wp_die(
      'Saving is disabled - Site is in historical preservation mode.',
      'Action Blocked',
      array('response' => 403, 'back_link' => true)
    );
  };

  // Block saving server-side: admin forms and admin-ajax requests of
  // logged-in users. Visitors' own AJAX requests (comments, contact forms)
  // and the heartbeat still work.
  add_action('admin_init', function () use ($historical_preservation_blocked) {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen check.
    if (isset($_GET['page']) && $_GET['page'] === 'historical-preservation') {
      return;
    }
    if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
      return;
    }
    if (wp_doing_ajax()) {
      // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only the action name is read, to let the heartbeat through.
      $action = isset($_REQUEST['action']) ? sanitize_key(wp_unslash($_REQUEST['action'])) : '';
      if (!is_user_logged_in() || $action === 'heartbeat') {
        return;
      }
    }
    $historical_preservation_blocked();
  });

  // The block editor, and anything else that edits content, saves through
  // the REST API, which never runs admin_init.
  add_filter('rest_pre_dispatch', function ($result, $server, $request) {
    if ($result !== null || in_array($request->get_method(), array('GET', 'HEAD', 'OPTIONS'), true)) {
      return $result;
    }
    if (!current_user_can('edit_posts')) {
      return $result; // Visitors' requests, such as a shop cart, are not edits.
    }
    return new WP_Error('historical_preservation', 'Saving is disabled - Site is in historical preservation mode.', array('status' => 403));
  }, 10, 3);

  // XML-RPC clients edit content too.
  add_filter('xmlrpc_enabled', '__return_false');
}

// Activation hook
register_activation_hook(__FILE__, function () {
  add_option('historical_preservation_enabled', false);
});
