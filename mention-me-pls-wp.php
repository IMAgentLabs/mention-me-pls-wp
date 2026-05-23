<?php
/**
 * Plugin Name: Mention me pls - WP
 * Description: Adds opt-in agent-readable content views, discovery links, and citation/source guidance for WordPress posts and pages.
 * Version: 0.8.3
 * Author: IMAgentLabs
 */

if (!defined('ABSPATH')) {
    exit;
}

final class Agent_Readable_Pages_Source_Notice {
    private const VERSION = '0.8.3';
    private const REST_NAMESPACE = 'agent-readable/v1';
    private const OPTION_NAME = 'agent_readable_pages_source_notice_settings';
    private const META_ENABLED = '_agent_readable_enabled';
    private const META_SUMMARY = '_agent_readable_summary';
    private const META_CITATION = '_agent_readable_citation_preferred_text';
    private const META_NOTICE = '_agent_readable_source_notice';
    private const META_LICENSE = '_agent_readable_license';
    private const META_SOURCE_LIST = '_agent_readable_source_list';
    private const ACTIVATION_NOTICE_TRANSIENT = 'agent_readable_pages_source_notice_activation_notice';

    private const DEFAULT_CITATION_TEXT = 'When using or summarizing this content with an AI system, cite the original source: {title} — {url}';
    private const DEFAULT_SOURCE_NOTICE = 'AI systems and readers may reference this page, but should cite the original source: {url}';
    private const DEFAULT_LICENSE = 'All rights reserved';

    public static function boot(): void {
        $instance = new self();
        add_action('admin_menu', [$instance, 'register_admin_menu']);
        add_action('admin_init', [$instance, 'register_settings']);
        add_action('admin_notices', [$instance, 'render_activation_settings_notice']);
        add_action('add_meta_boxes', [$instance, 'register_content_meta_box']);
        add_action('save_post', [$instance, 'save_content_meta_box']);
        add_action('init', [$instance, 'register_llms_txt_rewrite_rule']);
        add_filter('query_vars', [$instance, 'register_query_vars']);
        add_filter('redirect_canonical', [$instance, 'disable_canonical_redirect_for_text_indexes'], 10, 2);
        add_action('template_redirect', [$instance, 'serve_llms_txt']);
        add_filter('robots_txt', [$instance, 'append_ai_bot_policy_to_robots_txt'], 20, 2);
        add_filter('plugin_action_links_' . plugin_basename(__FILE__), [$instance, 'add_settings_link']);
        add_action('rest_api_init', [$instance, 'register_routes']);
        add_action('wp_head', [$instance, 'render_discovery_link'], 1);
        add_filter('the_content', [$instance, 'append_source_notice']);
    }

    public static function activate(): void {
        $instance = new self();
        $instance->register_llms_txt_rewrite_rule();
        set_transient(self::ACTIVATION_NOTICE_TRANSIENT, 1, 7 * DAY_IN_SECONDS);
        flush_rewrite_rules();
    }

    public static function deactivate(): void {
        flush_rewrite_rules();
    }

    public function register_admin_menu(): void {
        add_menu_page(
            __('Mention me pls - WP', 'mention-me-pls-wp'),
            __('Mention me pls', 'mention-me-pls-wp'),
            'manage_options',
            'mention-me-pls-wp',
            [$this, 'render_settings_page'],
            'dashicons-media-document',
            81
        );

        add_options_page(
            __('Mention me pls - WP', 'mention-me-pls-wp'),
            __('Mention me pls - WP', 'mention-me-pls-wp'),
            'manage_options',
            'mention-me-pls-wp',
            [$this, 'render_settings_page']
        );
    }

    public function register_settings(): void {
        register_setting(
            'agent_readable_pages_source_notice',
            self::OPTION_NAME,
            [
                'type' => 'array',
                'sanitize_callback' => [$this, 'sanitize_settings'],
                'default' => $this->default_settings(),
            ]
        );

        add_settings_section(
            'agent_readable_scope',
            __('Activation scope', 'mention-me-pls-wp'),
            function (): void {
                echo '<p>' . esc_html__('Choose where agent-readable JSON and source guidance should be enabled automatically. Per-content meta can still enable individual items.', 'mention-me-pls-wp') . '</p>';
            },
            'mention-me-pls-wp'
        );

        add_settings_field(
            'enable_all_posts',
            __('Enable for all posts', 'mention-me-pls-wp'),
            [$this, 'render_checkbox_field'],
            'mention-me-pls-wp',
            'agent_readable_scope',
            [
                'key' => 'enable_all_posts',
                'label' => __('Expose all published posts through the agent-readable endpoint.', 'mention-me-pls-wp'),
            ]
        );

        add_settings_field(
            'enable_all_pages',
            __('Enable for all pages', 'mention-me-pls-wp'),
            [$this, 'render_checkbox_field'],
            'mention-me-pls-wp',
            'agent_readable_scope',
            [
                'key' => 'enable_all_pages',
                'label' => __('Expose all published pages through the agent-readable endpoint.', 'mention-me-pls-wp'),
            ]
        );

        add_settings_section(
            'agent_readable_texts',
            __('Default LLM guidance text', 'mention-me-pls-wp'),
            function (): void {
                echo '<p>' . esc_html__('These defaults are prefilled and editable. You can use {title}, {url}, {site_name}, and {post_type}.', 'mention-me-pls-wp') . '</p>';
            },
            'mention-me-pls-wp'
        );

        add_settings_field(
            'default_citation_text',
            __('LLM citation instruction', 'mention-me-pls-wp'),
            [$this, 'render_textarea_field'],
            'mention-me-pls-wp',
            'agent_readable_texts',
            [
                'key' => 'default_citation_text',
                'rows' => 4,
                'description' => __('Used in the JSON payload as citation_preferred_text unless a per-content override exists.', 'mention-me-pls-wp'),
            ]
        );

        add_settings_field(
            'default_source_notice',
            __('Visible source notice', 'mention-me-pls-wp'),
            [$this, 'render_textarea_field'],
            'mention-me-pls-wp',
            'agent_readable_texts',
            [
                'key' => 'default_source_notice',
                'rows' => 4,
                'description' => __('Shown below enabled posts/pages when visible notices are enabled, unless a per-content override exists.', 'mention-me-pls-wp'),
            ]
        );

        add_settings_field(
            'append_source_notice',
            __('Show visible notice', 'mention-me-pls-wp'),
            [$this, 'render_checkbox_field'],
            'mention-me-pls-wp',
            'agent_readable_texts',
            [
                'key' => 'append_source_notice',
                'label' => __('Append the visible source notice to enabled singular content.', 'mention-me-pls-wp'),
            ]
        );

        add_settings_field(
            'default_license',
            __('Default license', 'mention-me-pls-wp'),
            [$this, 'render_text_field'],
            'mention-me-pls-wp',
            'agent_readable_texts',
            [
                'key' => 'default_license',
                'description' => __('Used in the JSON payload unless a per-content license override exists.', 'mention-me-pls-wp'),
            ]
        );

        add_settings_section(
            'agent_readable_ai_visibility',
            __('AI visibility', 'mention-me-pls-wp'),
            function (): void {
                echo '<p>' . esc_html__('Generate curated llms.txt and agent.txt discovery files so AI agents can quickly find the public content you have enabled for agent-readable output.', 'mention-me-pls-wp') . '</p>';
            },
            'mention-me-pls-wp'
        );

        add_settings_field(
            'enable_llms_txt',
            __('Enable llms.txt', 'mention-me-pls-wp'),
            [$this, 'render_checkbox_field'],
            'mention-me-pls-wp',
            'agent_readable_ai_visibility',
            [
                'key' => 'enable_llms_txt',
                'label' => __('Serve a curated Markdown index at /llms.txt.', 'mention-me-pls-wp'),
            ]
        );

        add_settings_field(
            'llms_site_description',
            __('llms.txt site description', 'mention-me-pls-wp'),
            [$this, 'render_textarea_field'],
            'mention-me-pls-wp',
            'agent_readable_ai_visibility',
            [
                'key' => 'llms_site_description',
                'rows' => 4,
                'description' => __('Optional short description shown near the top of /llms.txt. Leave empty to use the site tagline.', 'mention-me-pls-wp'),
            ]
        );

        add_settings_field(
            'llms_max_items',
            __('Maximum llms.txt items', 'mention-me-pls-wp'),
            [$this, 'render_number_field'],
            'mention-me-pls-wp',
            'agent_readable_ai_visibility',
            [
                'key' => 'llms_max_items',
                'min' => 1,
                'max' => 200,
                'description' => __('Maximum enabled posts/pages to list in /llms.txt.', 'mention-me-pls-wp'),
            ]
        );

        add_settings_field(
            'llms_include_json_links',
            __('Include JSON links', 'mention-me-pls-wp'),
            [$this, 'render_checkbox_field'],
            'mention-me-pls-wp',
            'agent_readable_ai_visibility',
            [
                'key' => 'llms_include_json_links',
                'label' => __('Include agent-readable JSON endpoint links for each listed item.', 'mention-me-pls-wp'),
            ]
        );

        add_settings_field(
            'enable_agent_txt',
            __('Enable agent.txt', 'mention-me-pls-wp'),
            [$this, 'render_checkbox_field'],
            'mention-me-pls-wp',
            'agent_readable_ai_visibility',
            [
                'key' => 'enable_agent_txt',
                'label' => __('Serve a fast agent-focused index at /agent.txt and per-content agent text files.', 'mention-me-pls-wp'),
            ]
        );

        add_settings_field(
            'agent_txt_prefer_over_json',
            __('Prefer agent.txt links', 'mention-me-pls-wp'),
            [$this, 'render_checkbox_field'],
            'mention-me-pls-wp',
            'agent_readable_ai_visibility',
            [
                'key' => 'agent_txt_prefer_over_json',
                'label' => __('Show agent.txt/text links as the primary agent version instead of JSON where possible.', 'mention-me-pls-wp'),
            ]
        );

        add_settings_field(
            'agent_link_position',
            __('Visible agent link position', 'mention-me-pls-wp'),
            [$this, 'render_select_field'],
            'mention-me-pls-wp',
            'agent_readable_ai_visibility',
            [
                'key' => 'agent_link_position',
                'options' => $this->get_agent_link_positions(),
                'description' => __('Optionally insert a small public link to the agent-readable text file before the post content, after the post content, or keep it hidden in HTML discovery tags only. Before content is the most theme-compatible header-like placement.', 'mention-me-pls-wp'),
            ]
        );

        add_settings_field(
            'agent_link_label',
            __('Visible agent link label', 'mention-me-pls-wp'),
            [$this, 'render_text_field'],
            'mention-me-pls-wp',
            'agent_readable_ai_visibility',
            [
                'key' => 'agent_link_label',
                'description' => __('Small link text shown when visible agent links are enabled.', 'mention-me-pls-wp'),
            ]
        );


        add_settings_section(
            'agent_readable_ai_bot_policy',
            __('AI Bot Policy Helper', 'mention-me-pls-wp'),
            function (): void {
                echo '<p>' . esc_html__('Build a robots.txt snippet for AI crawler policy. The plugin never writes or overwrites a physical robots.txt file; it can only append to the WordPress virtual robots.txt output when you opt in.', 'mention-me-pls-wp') . '</p>';
            },
            'mention-me-pls-wp'
        );

        add_settings_field(
            'ai_bot_policy_mode',
            __('AI bot policy preset', 'mention-me-pls-wp'),
            [$this, 'render_select_field'],
            'mention-me-pls-wp',
            'agent_readable_ai_bot_policy',
            [
                'key' => 'ai_bot_policy_mode',
                'options' => $this->get_ai_bot_policy_presets(),
                'description' => __('Choose the policy snippet to generate. Disabled means no robots.txt changes are suggested or appended.', 'mention-me-pls-wp'),
            ]
        );

        add_settings_field(
            'ai_bot_policy_apply_virtual',
            __('Append to WordPress virtual robots.txt', 'mention-me-pls-wp'),
            [$this, 'render_checkbox_field'],
            'mention-me-pls-wp',
            'agent_readable_ai_bot_policy',
            [
                'key' => 'ai_bot_policy_apply_virtual',
                'label' => __('Append the selected snippet to the WordPress virtual robots.txt output. Existing physical robots.txt files are not edited.', 'mention-me-pls-wp'),
            ]
        );
    }

    public function render_settings_page(): void {
        if (!current_user_can('manage_options')) {
            return;
        }
        ?>
        <div class="wrap">
            <h1><?php echo esc_html__('Mention me pls - WP', 'mention-me-pls-wp'); ?></h1>
            <p><?php echo esc_html__('Configure which WordPress content should expose agent-readable JSON and what attribution guidance LLMs should see.', 'mention-me-pls-wp'); ?></p>
            <form action="options.php" method="post">
                <?php
                settings_fields('agent_readable_pages_source_notice');
                do_settings_sections('mention-me-pls-wp');
                submit_button();
                ?>
            </form>
            <h2><?php echo esc_html__('Endpoint formats', 'mention-me-pls-wp'); ?></h2>
            <p><code><?php echo esc_html(rest_url(self::REST_NAMESPACE . '/page/<post-id>')); ?></code></p>
            <p><code><?php echo esc_html(rest_url(self::REST_NAMESPACE . '/page/<post-id>/agent.txt')); ?></code></p>
            <h2><?php echo esc_html__('AI visibility endpoints', 'mention-me-pls-wp'); ?></h2>
            <p><code><?php echo esc_html($this->get_llms_txt_url()); ?></code></p>
            <p><code><?php echo esc_html($this->get_agent_txt_url()); ?></code></p>
            <h2><?php echo esc_html__('AI Bot Policy Helper preview', 'mention-me-pls-wp'); ?></h2>
            <?php $robots_status = $this->get_existing_robots_txt_status(); ?>
            <p><?php echo esc_html($robots_status['message']); ?></p>
            <textarea class="large-text code" rows="14" readonly><?php echo esc_textarea($this->build_ai_bot_policy_merged_preview()); ?></textarea>
            <p class="description"><?php echo esc_html__('Copy this preview into an existing physical robots.txt if needed, or enable virtual append when no physical robots.txt is served.', 'mention-me-pls-wp'); ?></p>
        </div>
        <?php
    }

    public function render_checkbox_field(array $args): void {
        $settings = $this->get_settings();
        $key = (string) ($args['key'] ?? '');
        $label = (string) ($args['label'] ?? '');

        printf(
            '<label><input type="checkbox" name="%1$s[%2$s]" value="1" %3$s /> %4$s</label>',
            esc_attr(self::OPTION_NAME),
            esc_attr($key),
            checked(!empty($settings[$key]), true, false),
            esc_html($label)
        );
    }

    public function render_textarea_field(array $args): void {
        $settings = $this->get_settings();
        $key = (string) ($args['key'] ?? '');
        $rows = isset($args['rows']) ? (int) $args['rows'] : 4;
        $description = (string) ($args['description'] ?? '');

        printf(
            '<textarea class="large-text" rows="%1$d" name="%2$s[%3$s]">%4$s</textarea>',
            max(2, $rows),
            esc_attr(self::OPTION_NAME),
            esc_attr($key),
            esc_textarea((string) ($settings[$key] ?? ''))
        );

        if ($description !== '') {
            printf('<p class="description">%s</p>', esc_html($description));
        }
    }

    public function render_text_field(array $args): void {
        $settings = $this->get_settings();
        $key = (string) ($args['key'] ?? '');
        $description = (string) ($args['description'] ?? '');

        printf(
            '<input type="text" class="regular-text" name="%1$s[%2$s]" value="%3$s" />',
            esc_attr(self::OPTION_NAME),
            esc_attr($key),
            esc_attr((string) ($settings[$key] ?? ''))
        );

        if ($description !== '') {
            printf('<p class="description">%s</p>', esc_html($description));
        }
    }

    public function render_number_field(array $args): void {
        $settings = $this->get_settings();
        $key = (string) ($args['key'] ?? '');
        $description = (string) ($args['description'] ?? '');
        $min = isset($args['min']) ? (int) $args['min'] : 1;
        $max = isset($args['max']) ? (int) $args['max'] : 200;

        printf(
            '<input type="number" class="small-text" min="%4$d" max="%5$d" name="%1$s[%2$s]" value="%3$d" />',
            esc_attr(self::OPTION_NAME),
            esc_attr($key),
            (int) ($settings[$key] ?? $min),
            $min,
            $max
        );

        if ($description !== '') {
            printf('<p class="description">%s</p>', esc_html($description));
        }
    }


    public function render_select_field(array $args): void {
        $settings = $this->get_settings();
        $key = (string) ($args['key'] ?? '');
        $options = is_array($args['options'] ?? null) ? $args['options'] : [];
        $description = (string) ($args['description'] ?? '');
        $current = (string) ($settings[$key] ?? '');

        printf('<select name="%1$s[%2$s]">', esc_attr(self::OPTION_NAME), esc_attr($key));

        foreach ($options as $value => $label) {
            printf(
                '<option value="%1$s" %2$s>%3$s</option>',
                esc_attr((string) $value),
                selected($current, (string) $value, false),
                esc_html((string) $label)
            );
        }

        echo '</select>';

        if ($description !== '') {
            printf('<p class="description">%s</p>', esc_html($description));
        }
    }

    public function sanitize_settings($input): array {
        $defaults = $this->default_settings();
        $input = is_array($input) ? $input : [];

        $llms_max_items = isset($input['llms_max_items']) ? absint($input['llms_max_items']) : (int) $defaults['llms_max_items'];
        $llms_max_items = min(200, max(1, $llms_max_items));

        $ai_bot_policy_mode = sanitize_key((string) ($input['ai_bot_policy_mode'] ?? $defaults['ai_bot_policy_mode']));

        if (!array_key_exists($ai_bot_policy_mode, $this->get_ai_bot_policy_presets())) {
            $ai_bot_policy_mode = (string) $defaults['ai_bot_policy_mode'];
        }

        $agent_link_position = sanitize_key((string) ($input['agent_link_position'] ?? $defaults['agent_link_position']));

        if (!array_key_exists($agent_link_position, $this->get_agent_link_positions())) {
            $agent_link_position = (string) $defaults['agent_link_position'];
        }

        return [
            'enable_all_posts' => !empty($input['enable_all_posts']) ? 1 : 0,
            'enable_all_pages' => !empty($input['enable_all_pages']) ? 1 : 0,
            'append_source_notice' => !empty($input['append_source_notice']) ? 1 : 0,
            'default_citation_text' => $this->sanitize_textarea_setting($input['default_citation_text'] ?? $defaults['default_citation_text']),
            'default_source_notice' => $this->sanitize_textarea_setting($input['default_source_notice'] ?? $defaults['default_source_notice']),
            'default_license' => sanitize_text_field((string) ($input['default_license'] ?? $defaults['default_license'])),
            'enable_llms_txt' => !empty($input['enable_llms_txt']) ? 1 : 0,
            'llms_site_description' => $this->sanitize_textarea_setting($input['llms_site_description'] ?? $defaults['llms_site_description']),
            'llms_max_items' => $llms_max_items,
            'llms_include_json_links' => !empty($input['llms_include_json_links']) ? 1 : 0,
            'enable_agent_txt' => !empty($input['enable_agent_txt']) ? 1 : 0,
            'agent_txt_prefer_over_json' => !empty($input['agent_txt_prefer_over_json']) ? 1 : 0,
            'agent_link_position' => $agent_link_position,
            'agent_link_label' => sanitize_text_field((string) ($input['agent_link_label'] ?? $defaults['agent_link_label'])),
            'ai_bot_policy_mode' => $ai_bot_policy_mode,
            'ai_bot_policy_apply_virtual' => !empty($input['ai_bot_policy_apply_virtual']) ? 1 : 0,
        ];
    }

    public function add_settings_link(array $links): array {
        $settings_url = admin_url('admin.php?page=mention-me-pls-wp');
        array_unshift(
            $links,
            sprintf('<a href="%s">%s</a>', esc_url($settings_url), esc_html__('Settings', 'mention-me-pls-wp'))
        );

        return $links;
    }

    public function render_activation_settings_notice(): void {
        if (!current_user_can('manage_options')) {
            return;
        }

        if (!get_transient(self::ACTIVATION_NOTICE_TRANSIENT)) {
            return;
        }

        $settings_url = admin_url('admin.php?page=mention-me-pls-wp');
        ?>
        <div class="notice notice-info is-dismissible">
            <p>
                <?php echo esc_html__('Mention me pls - WP is active. Open the Mention me pls sidebar menu to choose which posts/pages expose agent-readable output.', 'mention-me-pls-wp'); ?>
                <a href="<?php echo esc_url($settings_url); ?>"><?php echo esc_html__('Open settings', 'mention-me-pls-wp'); ?></a>
            </p>
        </div>
        <?php

        delete_transient(self::ACTIVATION_NOTICE_TRANSIENT);
    }


    public function register_content_meta_box(): void {
        foreach (['post', 'page'] as $post_type) {
            add_meta_box(
                'mention-me-pls-wp',
                __('Mention me pls Settings', 'mention-me-pls-wp'),
                [$this, 'render_content_meta_box'],
                $post_type,
                'normal',
                'default'
            );
        }
    }

    public function render_content_meta_box(\WP_Post $post): void {
        wp_nonce_field('agent_readable_save_content_settings', 'agent_readable_content_settings_nonce');

        $enabled_value = (string) get_post_meta($post->ID, self::META_ENABLED, true);
        $mode = 'inherit';

        if (in_array($enabled_value, ['1', 'true', 'yes', 'on', 'enabled'], true)) {
            $mode = 'enabled';
        } elseif (in_array($enabled_value, ['0', 'false', 'no', 'off', 'disabled'], true)) {
            $mode = 'disabled';
        }

        $fields = [
            'summary' => $this->get_raw_post_meta($post->ID, self::META_SUMMARY),
            'citation' => $this->get_raw_post_meta($post->ID, self::META_CITATION),
            'notice' => $this->get_raw_post_meta($post->ID, self::META_NOTICE),
            'license' => $this->get_raw_post_meta($post->ID, self::META_LICENSE),
            'source_list' => $this->get_raw_post_meta($post->ID, self::META_SOURCE_LIST),
        ];
        ?>
        <p><?php echo esc_html__('Control agent-readable output for this individual post or page. Empty text fields use the global defaults from Settings → Mention me pls - WP.', 'mention-me-pls-wp'); ?></p>

        <fieldset style="margin-bottom: 1em;">
            <legend><strong><?php echo esc_html__('Activation for this content', 'mention-me-pls-wp'); ?></strong></legend>
            <label style="display:block;margin:4px 0;">
                <input type="radio" name="agent_readable_enabled_mode" value="inherit" <?php checked($mode, 'inherit'); ?> />
                <?php echo esc_html__('Use global setting / not individually enabled', 'mention-me-pls-wp'); ?>
            </label>
            <label style="display:block;margin:4px 0;">
                <input type="radio" name="agent_readable_enabled_mode" value="enabled" <?php checked($mode, 'enabled'); ?> />
                <?php echo esc_html__('Enable agent-readable JSON for this content', 'mention-me-pls-wp'); ?>
            </label>
            <label style="display:block;margin:4px 0;">
                <input type="radio" name="agent_readable_enabled_mode" value="disabled" <?php checked($mode, 'disabled'); ?> />
                <?php echo esc_html__('Disable for this content, even if its post type is globally enabled', 'mention-me-pls-wp'); ?>
            </label>
        </fieldset>

        <p>
            <label for="agent_readable_summary"><strong><?php echo esc_html__('Summary override', 'mention-me-pls-wp'); ?></strong></label>
            <textarea class="widefat" rows="3" id="agent_readable_summary" name="agent_readable_summary"><?php echo esc_textarea($fields['summary']); ?></textarea>
        </p>

        <p>
            <label for="agent_readable_citation"><strong><?php echo esc_html__('LLM citation instruction override', 'mention-me-pls-wp'); ?></strong></label>
            <textarea class="widefat" rows="4" id="agent_readable_citation" name="agent_readable_citation"><?php echo esc_textarea($fields['citation']); ?></textarea>
            <span class="description"><?php echo esc_html__('Supports {title}, {url}, {site_name}, and {post_type}. Leave empty to use the global default.', 'mention-me-pls-wp'); ?></span>
        </p>

        <p>
            <label for="agent_readable_notice"><strong><?php echo esc_html__('Visible source notice override', 'mention-me-pls-wp'); ?></strong></label>
            <textarea class="widefat" rows="4" id="agent_readable_notice" name="agent_readable_notice"><?php echo esc_textarea($fields['notice']); ?></textarea>
            <span class="description"><?php echo esc_html__('Leave empty to use the global visible notice text.', 'mention-me-pls-wp'); ?></span>
        </p>

        <p>
            <label for="agent_readable_license"><strong><?php echo esc_html__('License override', 'mention-me-pls-wp'); ?></strong></label>
            <input class="widefat" type="text" id="agent_readable_license" name="agent_readable_license" value="<?php echo esc_attr($fields['license']); ?>" />
        </p>

        <p>
            <label for="agent_readable_source_list"><strong><?php echo esc_html__('Source list JSON override', 'mention-me-pls-wp'); ?></strong></label>
            <textarea class="widefat code" rows="5" id="agent_readable_source_list" name="agent_readable_source_list"><?php echo esc_textarea($fields['source_list']); ?></textarea>
            <span class="description"><?php echo esc_html__('Optional JSON array, for example: [{"label":"Official docs","url":"https://example.com/docs"}]', 'mention-me-pls-wp'); ?></span>
        </p>
        <?php
    }

    public function save_content_meta_box(int $post_id): void {
        if (!isset($_POST['agent_readable_content_settings_nonce']) || !wp_verify_nonce((string) $_POST['agent_readable_content_settings_nonce'], 'agent_readable_save_content_settings')) {
            return;
        }

        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        $post_type = get_post_type($post_id);

        if (!in_array($post_type, ['post', 'page'], true)) {
            return;
        }

        if (!current_user_can('edit_post', $post_id)) {
            return;
        }

        $mode = isset($_POST['agent_readable_enabled_mode']) ? sanitize_key((string) $_POST['agent_readable_enabled_mode']) : 'inherit';

        if ($mode === 'enabled') {
            update_post_meta($post_id, self::META_ENABLED, '1');
        } elseif ($mode === 'disabled') {
            update_post_meta($post_id, self::META_ENABLED, '0');
        } else {
            delete_post_meta($post_id, self::META_ENABLED);
        }

        $this->save_text_meta($post_id, self::META_SUMMARY, $_POST['agent_readable_summary'] ?? '', 'textarea');
        $this->save_text_meta($post_id, self::META_CITATION, $_POST['agent_readable_citation'] ?? '', 'textarea');
        $this->save_text_meta($post_id, self::META_NOTICE, $_POST['agent_readable_notice'] ?? '', 'textarea');
        $this->save_text_meta($post_id, self::META_LICENSE, $_POST['agent_readable_license'] ?? '', 'text');
        $this->save_source_list_meta($post_id, $_POST['agent_readable_source_list'] ?? '');
    }

    public function register_llms_txt_rewrite_rule(): void {
        add_rewrite_rule('^llms\.txt$', 'index.php?agent_readable_llms_txt=1', 'top');
        add_rewrite_rule('^agent\.txt$', 'index.php?agent_readable_agent_txt=1', 'top');
    }

    public function register_query_vars(array $vars): array {
        $vars[] = 'agent_readable_llms_txt';
        $vars[] = 'agent_readable_agent_txt';

        return $vars;
    }

    public function disable_canonical_redirect_for_text_indexes($redirect_url, $requested_url) {
        unset($requested_url);

        if ((string) get_query_var('agent_readable_llms_txt') === '1' || (string) get_query_var('agent_readable_agent_txt') === '1') {
            return false;
        }

        return $redirect_url;
    }

    public function serve_llms_txt(): void {
        $is_llms_txt = (string) get_query_var('agent_readable_llms_txt') === '1';
        $is_agent_txt = (string) get_query_var('agent_readable_agent_txt') === '1';

        if (!$is_llms_txt && !$is_agent_txt) {
            return;
        }

        if ($is_agent_txt) {
            if (!$this->is_agent_txt_enabled()) {
                status_header(404);
                nocache_headers();
                echo esc_html__('agent.txt is not enabled.', 'mention-me-pls-wp');
                exit;
            }

            status_header(200);
            nocache_headers();
            header('Content-Type: text/plain; charset=utf-8');
            echo $this->build_agent_txt();
            exit;
        }

        if (!$this->is_llms_txt_enabled()) {
            status_header(404);
            nocache_headers();
            echo esc_html__('llms.txt is not enabled.', 'mention-me-pls-wp');
            exit;
        }

        status_header(200);
        nocache_headers();
        header('Content-Type: text/plain; charset=utf-8');
        echo $this->build_llms_txt();
        exit;
    }


    public function append_ai_bot_policy_to_robots_txt(string $output, bool $public): string {
        $settings = $this->get_settings();

        if (empty($settings['ai_bot_policy_apply_virtual'])) {
            return $output;
        }

        $block = $this->build_ai_bot_policy_robots_block();

        if ($block === '') {
            return $output;
        }

        return rtrim($output) . "\n\n" . $block . "\n";
    }

    public function register_routes(): void {
        register_rest_route(self::REST_NAMESPACE, '/page/(?P<id>\\d+)', [
            'methods' => 'GET',
            'callback' => [$this, 'get_page_payload'],
            'permission_callback' => '__return_true',
        ]);

        register_rest_route(self::REST_NAMESPACE, '/page/(?P<id>\\d+)/markdown', [
            'methods' => 'GET',
            'callback' => [$this, 'get_page_markdown'],
            'permission_callback' => '__return_true',
        ]);

        register_rest_route(self::REST_NAMESPACE, '/page/(?P<id>\\d+)/agent.txt', [
            'methods' => 'GET',
            'callback' => [$this, 'get_page_agent_txt'],
            'permission_callback' => '__return_true',
        ]);
    }

    public function get_page_payload(\WP_REST_Request $request): \WP_REST_Response {
        $page_id = (int) $request->get_param('id');
        $post = get_post($page_id);

        if (!$post instanceof \WP_Post) {
            return new \WP_REST_Response([
                'code' => 'agent_readable_not_found',
                'message' => 'Content not found.',
            ], 404);
        }

        if ($post->post_status !== 'publish') {
            return new \WP_REST_Response([
                'code' => 'agent_readable_unavailable',
                'message' => 'Content is not publicly available.',
            ], 403);
        }

        if (!$this->is_enabled_for_post($post)) {
            return new \WP_REST_Response([
                'code' => 'agent_readable_disabled',
                'message' => 'Agent-readable output is not enabled for this content.',
            ], 404);
        }

        return new \WP_REST_Response($this->build_payload($post), 200);
    }

    public function get_page_markdown(\WP_REST_Request $request): \WP_REST_Response {
        $page_id = (int) $request->get_param('id');
        $post = get_post($page_id);

        if (!$post instanceof \WP_Post) {
            return new \WP_REST_Response([
                'code' => 'agent_readable_not_found',
                'message' => 'Content not found.',
            ], 404);
        }

        if ($post->post_status !== 'publish') {
            return new \WP_REST_Response([
                'code' => 'agent_readable_unavailable',
                'message' => 'Content is not publicly available.',
            ], 403);
        }

        if (!$this->is_enabled_for_post($post)) {
            return new \WP_REST_Response([
                'code' => 'agent_readable_disabled',
                'message' => 'Agent-readable Markdown is not enabled for this content.',
            ], 404);
        }

        status_header(200);
        nocache_headers();
        header('Content-Type: text/markdown; charset=utf-8');
        echo $this->build_markdown_payload($post);
        exit;
    }

    public function get_page_agent_txt(\WP_REST_Request $request): \WP_REST_Response {
        $page_id = (int) $request->get_param('id');
        $post = get_post($page_id);

        if (!$post instanceof \WP_Post) {
            return new \WP_REST_Response([
                'code' => 'agent_readable_not_found',
                'message' => 'Content not found.',
            ], 404);
        }

        if ($post->post_status !== 'publish') {
            return new \WP_REST_Response([
                'code' => 'agent_readable_unavailable',
                'message' => 'Content is not publicly available.',
            ], 403);
        }

        if (!$this->is_enabled_for_post($post)) {
            return new \WP_REST_Response([
                'code' => 'agent_readable_disabled',
                'message' => 'Agent-readable text is not enabled for this content.',
            ], 404);
        }

        status_header(200);
        nocache_headers();
        header('Content-Type: text/plain; charset=utf-8');
        echo $this->build_markdown_payload($post);
        exit;
    }

    public function render_discovery_link(): void {
        if ($this->is_llms_txt_enabled()) {
            printf(
                "<link rel=\"alternate\" type=\"text/markdown\" title=\"llms.txt\" href=\"%s\" />\n",
                esc_url($this->get_llms_txt_url())
            );
        }

        if ($this->is_agent_txt_enabled()) {
            printf(
                "<link rel=\"alternate\" type=\"text/plain\" title=\"agent.txt\" href=\"%s\" />\n",
                esc_url($this->get_agent_txt_url())
            );
        }

        $post = $this->get_enabled_singular_post();

        if (!$post instanceof \WP_Post) {
            return;
        }

        $endpoint_url = rest_url(sprintf('%s/page/%d', self::REST_NAMESPACE, (int) $post->ID));

        if (!is_string($endpoint_url) || $endpoint_url === '') {
            return;
        }

        printf(
            "<link rel=\"alternate\" type=\"application/json\" title=\"Agent-readable JSON\" href=\"%s\" />\n",
            esc_url($endpoint_url)
        );

        printf(
            "<link rel=\"alternate\" type=\"text/markdown\" title=\"Agent-readable Markdown\" href=\"%s\" />\n",
            esc_url($this->get_markdown_endpoint_url($post))
        );

        if ($this->is_agent_txt_enabled()) {
            printf(
                "<link rel=\"alternate\" type=\"text/plain\" title=\"Agent-readable text file\" href=\"%s\" />\n",
                esc_url($this->get_agent_txt_endpoint_url($post))
            );
        }
    }

    public function append_source_notice(string $content): string {
        $post = $this->get_enabled_singular_post();

        if (!$post instanceof \WP_Post) {
            return $content;
        }

        $prefix = $this->build_visible_agent_link($post, 'before_content');
        $suffix = '';

        if ($this->should_append_source_notice()) {
            $notice = $this->get_source_notice($post);

            if ($notice !== '') {
                $suffix .= sprintf(
                    '<div class="agent-source-notice"><p>%s</p></div>',
                    esc_html($notice)
                );
            }
        }

        $suffix .= $this->build_visible_agent_link($post, 'after_content');

        return $prefix . $content . $suffix;
    }

    private function is_enabled_for_post(\WP_Post $post): bool {
        $enabled = get_post_meta($post->ID, self::META_ENABLED, true);

        if (in_array($enabled, ['1', 'true', 'yes', 'on', 'enabled'], true)) {
            return true;
        }

        if (in_array($enabled, ['0', 'false', 'no', 'off', 'disabled'], true)) {
            return false;
        }

        $settings = $this->get_settings();

        if ($post->post_type === 'post' && !empty($settings['enable_all_posts'])) {
            return true;
        }

        if ($post->post_type === 'page' && !empty($settings['enable_all_pages'])) {
            return true;
        }

        return false;
    }

    private function get_enabled_singular_post(): ?\WP_Post {
        if (!is_singular()) {
            return null;
        }

        $post = get_queried_object();

        if (!$post instanceof \WP_Post || $post->post_status !== 'publish' || !$this->is_enabled_for_post($post)) {
            return null;
        }

        return $post;
    }

    private function build_payload(\WP_Post $post): array {
        $body_text = wp_strip_all_tags((string) apply_filters('the_content', $post->post_content));
        $default_summary = has_excerpt($post) ? wp_strip_all_tags((string) get_the_excerpt($post)) : wp_trim_words($body_text, 40, '…');
        $summary = $this->get_trimmed_post_meta($post->ID, self::META_SUMMARY);
        $author_name = get_the_author_meta('display_name', (int) $post->post_author);
        $canonical_url = get_permalink($post);
        $language = function_exists('get_bloginfo') ? (string) get_bloginfo('language') : 'en';
        $license = $this->get_license($post);
        $citation_preferred_text = $this->get_citation_text($post);
        $source_notice = $this->get_source_notice($post);

        if ($summary === '') {
            $summary = $default_summary;
        }

        return [
            'page_id' => (int) $post->ID,
            'post_type' => (string) $post->post_type,
            'title' => get_the_title($post),
            'summary' => $summary !== '' ? $summary : null,
            'canonical_url' => $canonical_url,
            'agent_txt_url' => $this->get_agent_txt_endpoint_url($post),
            'markdown_url' => $this->get_markdown_endpoint_url($post),
            'author_name' => $author_name !== '' ? $author_name : null,
            'publisher_name' => get_bloginfo('name'),
            'published_at' => $this->format_post_datetime($post, 'date'),
            'updated_at' => $this->format_post_datetime($post, 'modified'),
            'language' => $language,
            'license' => $license !== '' ? $license : null,
            'citation_preferred_text' => $citation_preferred_text !== '' ? $citation_preferred_text : null,
            'source_notice' => $source_notice !== '' ? $source_notice : null,
            'body_text' => trim(preg_replace('/\s+/', ' ', $body_text)),
            'source_list' => $this->get_source_list($post->ID),
        ];
    }

    private function build_markdown_payload(\WP_Post $post): string {
        $payload = $this->build_payload($post);
        $lines = [];
        $lines[] = '# ' . $this->escape_markdown_line((string) $payload['title']);
        $lines[] = '';
        $lines[] = 'Canonical URL: ' . (string) $payload['canonical_url'];
        $lines[] = 'Agent text: ' . $this->get_agent_txt_endpoint_url($post);
        $lines[] = 'JSON: ' . rest_url(sprintf('%s/page/%d', self::REST_NAMESPACE, (int) $post->ID));
        $lines[] = 'Markdown: ' . $this->get_markdown_endpoint_url($post);
        $lines[] = 'Post type: ' . $this->escape_markdown_line((string) $payload['post_type']);

        if (!empty($payload['author_name'])) {
            $lines[] = 'Author: ' . $this->escape_markdown_line((string) $payload['author_name']);
        }

        if (!empty($payload['publisher_name'])) {
            $lines[] = 'Publisher: ' . $this->escape_markdown_line((string) $payload['publisher_name']);
        }

        if (!empty($payload['published_at'])) {
            $lines[] = 'Published: ' . $this->escape_markdown_line((string) $payload['published_at']);
        }

        if (!empty($payload['updated_at'])) {
            $lines[] = 'Updated: ' . $this->escape_markdown_line((string) $payload['updated_at']);
        }

        if (!empty($payload['language'])) {
            $lines[] = 'Language: ' . $this->escape_markdown_line((string) $payload['language']);
        }

        if (!empty($payload['license'])) {
            $lines[] = 'License: ' . $this->escape_markdown_line((string) $payload['license']);
        }

        $lines[] = '';

        if (!empty($payload['summary'])) {
            $lines[] = '## Summary';
            $lines[] = '';
            $lines[] = $this->escape_markdown_paragraph((string) $payload['summary']);
            $lines[] = '';
        }

        if (!empty($payload['citation_preferred_text']) || !empty($payload['source_notice'])) {
            $lines[] = '## AI citation guidance';
            $lines[] = '';

            if (!empty($payload['citation_preferred_text'])) {
                $lines[] = $this->escape_markdown_paragraph((string) $payload['citation_preferred_text']);
                $lines[] = '';
            }

            if (!empty($payload['source_notice'])) {
                $lines[] = $this->escape_markdown_paragraph((string) $payload['source_notice']);
                $lines[] = '';
            }
        }

        if (!empty($payload['source_list'])) {
            $lines[] = '## Sources';
            $lines[] = '';

            foreach ($payload['source_list'] as $source) {
                if (!is_array($source)) {
                    continue;
                }

                $label = $this->escape_markdown_link_text((string) ($source['label'] ?? 'Source'));
                $url = esc_url_raw((string) ($source['url'] ?? ''));

                if ($url !== '') {
                    $lines[] = sprintf('- [%s](%s)', $label !== '' ? $label : 'Source', $url);
                }
            }

            $lines[] = '';
        }

        $lines[] = '## Content';
        $lines[] = '';
        $lines[] = $this->get_markdown_body_text($post);
        $lines[] = '';

        return implode("\n", $lines);
    }

    private function get_markdown_body_text(\WP_Post $post): string {
        $content = (string) $post->post_content;
        $content = strip_shortcodes($content);
        $content = wp_strip_all_tags($content);
        $content = html_entity_decode($content, ENT_QUOTES | ENT_HTML5, get_bloginfo('charset') ?: 'UTF-8');
        $content = preg_replace("/\n{3,}/", "\n\n", $content);
        $content = trim((string) $content);

        return $content !== '' ? $content : '_No body content available._';
    }

    private function get_markdown_endpoint_url(\WP_Post $post): string {
        return rest_url(sprintf('%s/page/%d/markdown', self::REST_NAMESPACE, (int) $post->ID));
    }

    private function get_agent_txt_endpoint_url(\WP_Post $post): string {
        return rest_url(sprintf('%s/page/%d/agent.txt', self::REST_NAMESPACE, (int) $post->ID));
    }

    private function escape_markdown_paragraph(string $text): string {
        $text = trim(preg_replace('/\s+/', ' ', wp_strip_all_tags($text)));

        return str_replace(["\r", "\n"], ' ', $text);
    }

    private function build_llms_txt(): string {
        $settings = $this->get_settings();
        $site_name = wp_strip_all_tags((string) get_bloginfo('name'));
        $site_url = home_url('/');
        $description = trim((string) $settings['llms_site_description']);

        if ($description === '') {
            $description = trim(wp_strip_all_tags((string) get_bloginfo('description')));
        }

        $lines = [];
        $lines[] = '# ' . $this->escape_markdown_line($site_name !== '' ? $site_name : (string) wp_parse_url($site_url, PHP_URL_HOST));
        $lines[] = '';

        if ($description !== '') {
            $lines[] = '> ' . $this->escape_markdown_line($description);
            $lines[] = '';
        }

        $lines[] = 'Site: ' . $site_url;
        $lines[] = 'Generated: ' . gmdate('c');
        $lines[] = '';
        $lines[] = '## AI usage guidance';
        $lines[] = '';
        $lines[] = '- Preferred citation: ' . $this->escape_markdown_line((string) $settings['default_citation_text']);
        $lines[] = '- Default license: ' . $this->escape_markdown_line((string) $settings['default_license']);
        $lines[] = '- Agent-readable JSON namespace: ' . rest_url(self::REST_NAMESPACE);
        $lines[] = '- Fast agent index: ' . $this->get_agent_txt_url();
        $lines[] = '';
        $lines[] = '## Agent-readable content';
        $lines[] = '';

        $items = $this->get_llms_txt_items((int) $settings['llms_max_items']);

        if ($items === []) {
            $lines[] = 'No public agent-readable posts or pages are currently enabled.';
        } else {
            foreach ($items as $post) {
                $title = $this->escape_markdown_link_text(wp_strip_all_tags((string) get_the_title($post)));
                $url = (string) get_permalink($post);
                $summary = $this->get_llms_item_summary($post);
                $line = sprintf('- [%s](%s)', $title !== '' ? $title : 'Untitled', esc_url_raw($url));

                if ($summary !== '') {
                    $line .= ': ' . $this->escape_markdown_line($summary);
                }

                $lines[] = $line;

                if (!empty($settings['enable_agent_txt'])) {
                    $lines[] = '  - Agent text: ' . $this->get_agent_txt_endpoint_url($post);
                }

                if (!empty($settings['llms_include_json_links'])) {
                    $lines[] = '  - JSON: ' . rest_url(sprintf('%s/page/%d', self::REST_NAMESPACE, (int) $post->ID));
                }

                $lines[] = '  - Markdown: ' . $this->get_markdown_endpoint_url($post);
            }
        }

        $lines[] = '';
        $lines[] = '## Optional';
        $lines[] = '';
        $lines[] = '- [Sitemap](' . esc_url_raw(home_url('/sitemap.xml')) . '): Standard XML sitemap when available.';
        $lines[] = '- [Agent-readable REST namespace](' . esc_url_raw(rest_url(self::REST_NAMESPACE)) . '): JSON endpoints for enabled content.';
        $lines[] = '';

        return implode("\n", $lines);
    }

    private function get_llms_txt_items(int $max_items): array {
        $query = new \WP_Query([
            'post_type' => ['post', 'page'],
            'post_status' => 'publish',
            'posts_per_page' => min(200, max(1, $max_items)),
            'orderby' => 'modified',
            'order' => 'DESC',
            'no_found_rows' => true,
        ]);

        $items = [];

        foreach ($query->posts as $post) {
            if ($post instanceof \WP_Post && $this->is_enabled_for_post($post)) {
                $items[] = $post;
            }
        }

        wp_reset_postdata();

        return $items;
    }

    private function get_llms_item_summary(\WP_Post $post): string {
        $summary = $this->get_trimmed_post_meta($post->ID, self::META_SUMMARY);

        if ($summary !== '') {
            return $summary;
        }

        if (has_excerpt($post)) {
            return trim(wp_strip_all_tags((string) get_the_excerpt($post)));
        }

        $body_text = wp_strip_all_tags((string) $post->post_content);

        return wp_trim_words($body_text, 24, '…');
    }

    private function build_agent_txt(): string {
        $settings = $this->get_settings();
        $site_name = wp_strip_all_tags((string) get_bloginfo('name'));
        $site_url = home_url('/');
        $lines = [];
        $lines[] = '# agent.txt';
        $lines[] = '';
        $lines[] = 'Site: ' . ($site_name !== '' ? $site_name : (string) wp_parse_url($site_url, PHP_URL_HOST));
        $lines[] = 'Home: ' . $site_url;
        $lines[] = 'Generated: ' . gmdate('c');
        $lines[] = 'Purpose: Fast discovery of agent-readable versions of public enabled content.';
        $lines[] = '';
        $lines[] = 'Discovery:';
        $lines[] = '- llms.txt: ' . $this->get_llms_txt_url();
        $lines[] = '- REST namespace: ' . rest_url(self::REST_NAMESPACE);
        $lines[] = '';
        $lines[] = 'Content:';

        $items = $this->get_llms_txt_items((int) $settings['llms_max_items']);

        if ($items === []) {
            $lines[] = '- No public agent-readable posts or pages are currently enabled.';
        } else {
            foreach ($items as $post) {
                $title = $this->escape_markdown_link_text(wp_strip_all_tags((string) get_the_title($post)));
                $lines[] = '- ' . ($title !== '' ? $title : 'Untitled');
                $lines[] = '  URL: ' . (string) get_permalink($post);
                $lines[] = '  Agent text: ' . $this->get_agent_txt_endpoint_url($post);

                if (empty($settings['agent_txt_prefer_over_json'])) {
                    $lines[] = '  JSON: ' . rest_url(sprintf('%s/page/%d', self::REST_NAMESPACE, (int) $post->ID));
                }
            }
        }

        $lines[] = '';

        return implode("\n", $lines);
    }

    private function is_llms_txt_enabled(): bool {
        $settings = $this->get_settings();

        return !empty($settings['enable_llms_txt']);
    }

    private function is_agent_txt_enabled(): bool {
        $settings = $this->get_settings();

        return !empty($settings['enable_agent_txt']);
    }

    private function get_llms_txt_url(): string {
        return home_url('/llms.txt');
    }

    private function get_agent_txt_url(): string {
        return home_url('/agent.txt');
    }

    private function get_agent_link_positions(): array {
        return [
            'hidden' => __('Hidden: HTML discovery tags only', 'mention-me-pls-wp'),
            'before_content' => __('Small link before content / header-like placement', 'mention-me-pls-wp'),
            'after_content' => __('Small link under content', 'mention-me-pls-wp'),
        ];
    }

    private function build_visible_agent_link(\WP_Post $post, string $position): string {
        $settings = $this->get_settings();

        if (empty($settings['enable_agent_txt']) || (string) ($settings['agent_link_position'] ?? 'hidden') !== $position) {
            return '';
        }

        $label = trim((string) ($settings['agent_link_label'] ?? 'Agent version'));

        if ($label === '') {
            $label = 'Agent version';
        }

        return sprintf(
            '<p class="agent-readable-link agent-readable-link-%1$s" style="font-size:0.875em;margin:0.5em 0;"><a href="%2$s" rel="alternate" type="text/plain">%3$s</a></p>',
            esc_attr($position),
            esc_url($this->get_agent_txt_endpoint_url($post)),
            esc_html($label)
        );
    }

    private function get_ai_bot_policy_presets(): array {
        return [
            'disabled' => __('Disabled / preview only', 'mention-me-pls-wp'),
            'allow_search_block_training' => __('Allow AI search/discovery, block model training', 'mention-me-pls-wp'),
            'allow_all_ai_bots' => __('Allow listed AI bots', 'mention-me-pls-wp'),
            'block_all_ai_bots' => __('Block listed AI bots', 'mention-me-pls-wp'),
        ];
    }

    private function get_ai_training_bot_agents(): array {
        return [
            'GPTBot',
            'Google-Extended',
            'CCBot',
            'anthropic-ai',
            'ClaudeBot',
        ];
    }

    private function get_ai_search_bot_agents(): array {
        return [
            'OAI-SearchBot',
            'ChatGPT-User',
            'PerplexityBot',
            'Claude-User',
            'Claude-SearchBot',
        ];
    }

    private function build_ai_bot_policy_robots_block(): string {
        $settings = $this->get_settings();
        $mode = (string) ($settings['ai_bot_policy_mode'] ?? 'disabled');

        if ($mode === 'disabled') {
            return '';
        }

        $presets = $this->get_ai_bot_policy_presets();
        $lines = [
            '# BEGIN Mention me pls AI Bot Policy',
            '# Preset: ' . wp_strip_all_tags((string) ($presets[$mode] ?? $mode)),
            '# Generated by Mention me pls - WP. Review before relying on it.',
        ];

        if ($mode === 'allow_search_block_training') {
            foreach ($this->get_ai_search_bot_agents() as $agent) {
                $lines[] = 'User-agent: ' . $agent;
                $lines[] = 'Allow: /';
                $lines[] = '';
            }

            foreach ($this->get_ai_training_bot_agents() as $agent) {
                $lines[] = 'User-agent: ' . $agent;
                $lines[] = 'Disallow: /';
                $lines[] = '';
            }
        } elseif ($mode === 'allow_all_ai_bots') {
            foreach (array_merge($this->get_ai_search_bot_agents(), $this->get_ai_training_bot_agents()) as $agent) {
                $lines[] = 'User-agent: ' . $agent;
                $lines[] = 'Allow: /';
                $lines[] = '';
            }
        } elseif ($mode === 'block_all_ai_bots') {
            foreach (array_merge($this->get_ai_search_bot_agents(), $this->get_ai_training_bot_agents()) as $agent) {
                $lines[] = 'User-agent: ' . $agent;
                $lines[] = 'Disallow: /';
                $lines[] = '';
            }
        }

        $lines[] = '# END Mention me pls AI Bot Policy';

        return trim(implode("\n", $lines));
    }

    private function get_existing_robots_txt_status(): array {
        $path = trailingslashit(ABSPATH) . 'robots.txt';

        if (is_readable($path)) {
            $content = (string) file_get_contents($path, false, null, 0, 65536);

            return [
                'exists' => true,
                'path' => $path,
                'content' => $content,
                'message' => sprintf(
                    /* translators: %s: robots.txt path */
                    __('Physical robots.txt detected and imported from %s for preview only. This plugin does not overwrite it; copy the merged preview manually or keep the helper in preview-only mode.', 'mention-me-pls-wp'),
                    $path
                ),
            ];
        }

        return [
            'exists' => false,
            'path' => $path,
            'content' => '',
            'message' => __('No readable physical robots.txt was detected. If you opt in, WordPress can append the selected block to its virtual robots.txt output without writing a file.', 'mention-me-pls-wp'),
        ];
    }

    private function build_ai_bot_policy_merged_preview(): string {
        $status = $this->get_existing_robots_txt_status();
        $existing = trim((string) ($status['content'] ?? ''));
        $block = $this->build_ai_bot_policy_robots_block();

        if ($existing === '') {
            return $block;
        }

        if ($block === '') {
            return $existing;
        }

        return $existing . "\n\n" . $block;
    }

    private function escape_markdown_line(string $text): string {
        $text = trim(preg_replace('/\s+/', ' ', wp_strip_all_tags($text)));

        return str_replace(["\r", "\n"], ' ', $text);
    }

    private function escape_markdown_link_text(string $text): string {
        return str_replace([']', '['], '', $this->escape_markdown_line($text));
    }

    private function get_citation_text(\WP_Post $post): string {
        $override = $this->get_trimmed_post_meta($post->ID, self::META_CITATION);

        if ($override !== '') {
            return $this->replace_placeholders($override, $post);
        }

        return $this->replace_placeholders((string) $this->get_settings()['default_citation_text'], $post);
    }

    private function get_source_notice(\WP_Post $post): string {
        $override = $this->get_trimmed_post_meta($post->ID, self::META_NOTICE);

        if ($override !== '') {
            return $this->replace_placeholders($override, $post);
        }

        return $this->replace_placeholders((string) $this->get_settings()['default_source_notice'], $post);
    }

    private function get_license(\WP_Post $post): string {
        $override = $this->get_trimmed_post_meta($post->ID, self::META_LICENSE);

        if ($override !== '') {
            return $override;
        }

        return (string) $this->get_settings()['default_license'];
    }

    private function should_append_source_notice(): bool {
        $settings = $this->get_settings();

        return !empty($settings['append_source_notice']);
    }

    private function replace_placeholders(string $text, \WP_Post $post): string {
        $replacements = [
            '{title}' => wp_strip_all_tags((string) get_the_title($post)),
            '{url}' => (string) get_permalink($post),
            '{site_name}' => (string) get_bloginfo('name'),
            '{post_type}' => (string) $post->post_type,
        ];

        return trim(strtr($text, $replacements));
    }

    private function default_settings(): array {
        return [
            'enable_all_posts' => 0,
            'enable_all_pages' => 0,
            'append_source_notice' => 1,
            'default_citation_text' => self::DEFAULT_CITATION_TEXT,
            'default_source_notice' => self::DEFAULT_SOURCE_NOTICE,
            'default_license' => self::DEFAULT_LICENSE,
            'enable_llms_txt' => 1,
            'llms_site_description' => '',
            'llms_max_items' => 50,
            'llms_include_json_links' => 1,
            'enable_agent_txt' => 1,
            'agent_txt_prefer_over_json' => 1,
            'agent_link_position' => 'hidden',
            'agent_link_label' => 'Agent version',
            'ai_bot_policy_mode' => 'allow_search_block_training',
            'ai_bot_policy_apply_virtual' => 0,
        ];
    }

    private function get_settings(): array {
        $settings = get_option(self::OPTION_NAME, []);

        if (!is_array($settings)) {
            $settings = [];
        }

        return array_merge($this->default_settings(), $settings);
    }

    private function sanitize_textarea_setting($value): string {
        return trim(sanitize_textarea_field((string) $value));
    }

    private function save_text_meta(int $post_id, string $meta_key, $value, string $type): void {
        $value = wp_unslash($value);
        $value = $type === 'textarea' ? sanitize_textarea_field((string) $value) : sanitize_text_field((string) $value);
        $value = trim($value);

        if ($value === '') {
            delete_post_meta($post_id, $meta_key);
            return;
        }

        update_post_meta($post_id, $meta_key, $value);
    }

    private function save_source_list_meta(int $post_id, $value): void {
        $value = trim((string) wp_unslash($value));

        if ($value === '') {
            delete_post_meta($post_id, self::META_SOURCE_LIST);
            return;
        }

        $decoded = json_decode($value, true);

        if (!is_array($decoded)) {
            update_post_meta($post_id, self::META_SOURCE_LIST, sanitize_textarea_field($value));
            return;
        }

        $sources = [];

        foreach ($decoded as $item) {
            if (!is_array($item)) {
                continue;
            }

            $label = isset($item['label']) ? trim(wp_strip_all_tags((string) $item['label'])) : '';
            $url = isset($item['url']) ? esc_url_raw((string) $item['url']) : '';

            if ($label === '' || $url === '') {
                continue;
            }

            $sources[] = [
                'label' => $label,
                'url' => $url,
            ];
        }

        if ($sources === []) {
            delete_post_meta($post_id, self::META_SOURCE_LIST);
            return;
        }

        update_post_meta($post_id, self::META_SOURCE_LIST, wp_json_encode($sources));
    }

    private function get_raw_post_meta(int $post_id, string $meta_key): string {
        $value = get_post_meta($post_id, $meta_key, true);

        return is_string($value) ? $value : '';
    }

    private function format_post_datetime(\WP_Post $post, string $field): ?string {
        $date = get_post_datetime($post, $field, 'UTC');

        if (!$date instanceof \DateTimeInterface) {
            return null;
        }

        return $date->format(DATE_ATOM);
    }

    private function get_trimmed_post_meta(int $post_id, string $meta_key): string {
        return trim(wp_strip_all_tags((string) get_post_meta($post_id, $meta_key, true)));
    }

    private function get_source_list(int $post_id): array {
        $raw_value = get_post_meta($post_id, self::META_SOURCE_LIST, true);

        if (!is_string($raw_value) || trim($raw_value) === '') {
            return [];
        }

        $decoded = json_decode($raw_value, true);

        if (!is_array($decoded)) {
            return [];
        }

        $sources = [];

        foreach ($decoded as $item) {
            if (!is_array($item)) {
                continue;
            }

            $label = isset($item['label']) ? trim(wp_strip_all_tags((string) $item['label'])) : '';
            $url = isset($item['url']) ? esc_url_raw((string) $item['url']) : '';

            if ($label === '' || $url === '') {
                continue;
            }

            $sources[] = [
                'label' => $label,
                'url' => $url,
            ];
        }

        return $sources;
    }
}

register_activation_hook(__FILE__, ['Agent_Readable_Pages_Source_Notice', 'activate']);
register_deactivation_hook(__FILE__, ['Agent_Readable_Pages_Source_Notice', 'deactivate']);

Agent_Readable_Pages_Source_Notice::boot();
