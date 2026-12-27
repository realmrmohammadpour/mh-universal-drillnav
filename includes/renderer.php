<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class MHDN_Renderer {
    private $settings;
    private $menu;
    private $items = array();
    private $children = array();
    private $items_by_id = array();
    private $term_cache = array();
    private $menu_args;
    private $standard_menu = false;
    private $lazy_panels = false;
    private $depth_cache = array();

    public function __construct( $settings ) {
        $this->settings = wp_parse_args( is_array( $settings ) ? $settings : array(), MHDN_Plugin::defaults() );
        $this->settings['source'] = MHDN_Source::resolve( $this->settings['source'] );
        $this->standard_menu = 0 === strpos( $this->settings['source'], 'menu:' );
        $this->menu     = MHDN_Source::menu_object( $this->settings );
        $this->menu_args = (object) array(
            'menu'                 => $this->menu,
            'container'            => false,
            'container_class'      => '',
            'container_id'         => '',
            'container_aria_label' => '',
            'menu_class'           => 'menu',
            'menu_id'              => '',
            'echo'                 => false,
            'fallback_cb'          => false,
            'before'               => '',
            'after'                => '',
            'link_before'          => '',
            'link_after'           => '',
            'items_wrap'           => '%3$s',
            'item_spacing'         => 'discard',
            'depth'                => 0,
            'walker'               => '',
            'theme_location'       => '',
        );
    }

    public function render() {
        if ( ! $this->menu ) {
            return '';
        }

        $items = MHDN_Source::items( $this->settings );

        if ( empty( $items ) || is_wp_error( $items ) ) {
            return '';
        }

        // Clone and normalize before either current-page detection or filters.
        // A malformed third-party object must not produce PHP notices.
        $items = $this->normalize_items( $items );

        // Independent current-item detection: no private WordPress API calls.
        $this->apply_current_context_classes( $items );

        /**
         * Preserve the public object-level menu filter, but do not allow a
         * context-specific callback to erase the complete DrillNav source menu.
         */
        // Third-party menu filters expect genuine WP_Post menu items. Run them
        // for classic menus only; virtual block/taxonomy nodes are not WP_Post.
        if ( $this->standard_menu ) {
            $filtered_items = apply_filters( 'wp_nav_menu_objects', $items, $this->menu_args );
            if ( is_array( $filtered_items ) ) { $items = $filtered_items; }
        }

        $items = $this->normalize_items( $items );
        if ( ! $items ) { return ''; }

        usort(
            $items,
            static function ( $a, $b ) {
                return (int) $a->menu_order <=> (int) $b->menu_order;
            }
        );

        // Repair orphan/circular parent chains in linear time. Never write back
        // to WordPress menu objects: all items above are private clones.
        $valid_ids = array();
        foreach ( $items as $item ) { $valid_ids[ (int) $item->ID ] = $item; }
        foreach ( $items as $item ) {
            $parent = (int) $item->menu_item_parent;
            if ( ! isset( $valid_ids[ $parent ] ) || $parent === (int) $item->ID ) {
                $item->menu_item_parent = 0;
            }
        }
        $resolved = array();
        foreach ( $items as $item ) {
            $path = array();
            $cursor = (int) $item->ID;
            while ( $cursor && isset( $valid_ids[ $cursor ] ) && ! isset( $resolved[ $cursor ] ) ) {
                if ( isset( $path[ $cursor ] ) ) {
                    $valid_ids[ $cursor ]->menu_item_parent = 0;
                    break;
                }
                $path[ $cursor ] = true;
                $cursor = (int) $valid_ids[ $cursor ]->menu_item_parent;
            }
            foreach ( $path as $id => $unused ) { $resolved[ $id ] = true; }
        }
        foreach ( $items as $item ) {
            $id = (int) $item->ID;
            $parent = (int) $item->menu_item_parent;
            $this->items_by_id[ $id ] = $item;
            if ( ! isset( $this->children[ $parent ] ) ) { $this->children[ $parent ] = array(); }
            $this->children[ $parent ][] = $item;
        }

        $this->items = $items;
        $this->prime_category_data();
        $this->apply_visibility_rules();

        if ( empty( $this->children[0] ) ) {
            return '';
        }

        $mode = $this->settings['render_mode'];
        // Templates reduce connected DOM/style/layout work, not HTML transfer
        // size or PHP rendering. Small menus retain ordinary server rendering.
        $this->lazy_panels = 'lazy' === $mode || ( 'auto' === $mode && count( $this->items ) > 80 );
        $side        = $this->resolved_side();
        $instance_id = 'main-menu';
        $root_id     = 'mh-universal-mhdn-' . $instance_id;
        $breakpoint  = max( 320, min( 1600, absint( $this->settings['breakpoint'] ) ) );
        $duration    = max( 0, min( 600, absint( $this->settings['animation_duration'] ) ) );
        $title       = sanitize_text_field( $this->settings['nav_title'] );
        if ( '' === $title ) { $title = get_bloginfo( 'name' ); }
        if ( '' === $title ) { $title = MHDN_I18n::get( 'navigation' ); }

        ob_start();
        ?>
        <div
            id="<?php echo esc_attr( $root_id ); ?>"
            class="mhdn-root"
            data-design="<?php echo esc_attr( in_array( $this->settings['design_preset'], array('card','minimal','compact','catalog'), true ) ? $this->settings['design_preset'] : 'card' ); ?>"
            data-root-heading="<?php echo empty( $this->settings['show_root_heading'] ) ? '0' : '1'; ?>"
            data-panel-count="<?php echo empty( $this->settings['show_panel_count'] ) ? '0' : '1'; ?>"
            data-mhdn-root="<?php echo esc_attr( $instance_id ); ?>"
            data-mhdn-version="<?php echo esc_attr( MHDN_VERSION ); ?>"
            data-render-mode="<?php echo $this->lazy_panels ? 'lazy' : 'eager'; ?>"
            data-observer-scope="<?php echo 'header' === $this->settings['observer_scope'] ? 'header' : 'document'; ?>"
            data-observe-triggers="<?php echo ! empty( $this->settings['observe_triggers'] ) ? '1' : '0'; ?>"
            data-overlay-blur="<?php echo ! empty( $this->settings['overlay_blur'] ) ? '1' : '0'; ?>"
            data-item-count="<?php echo (int) count( $this->items ); ?>"
            data-state="closed"
            data-side="<?php echo esc_attr( $side ); ?>"
            data-breakpoint="<?php echo esc_attr( $breakpoint ); ?>"
            data-duration="<?php echo esc_attr( $duration ); ?>"
            data-overlay-close="<?php echo ! empty( $this->settings['overlay_close'] ) ? '1' : '0'; ?>"
            data-escape-close="<?php echo ! empty( $this->settings['escape_close'] ) ? '1' : '0'; ?>"
            data-reset-on-close="<?php echo ! empty( $this->settings['reset_on_close'] ) ? '1' : '0'; ?>"
            aria-hidden="true"
            inert
        >
            <div class="mhdn-overlay" data-mhdn-overlay aria-hidden="true"></div>
            <aside class="mhdn-drawer" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="<?php echo esc_attr( $root_id . '-dialog-title' ); ?>">
                <div class="mhdn-drawer__topbar">
                    <div class="mhdn-drawer__identity">
                        <?php if ( 'none' !== $this->settings['header_mark'] ) : ?>
                        <span class="mhdn-drawer__mark" aria-hidden="true">
                            <?php $logo = 'site_logo' === $this->settings['header_mark'] ? wp_get_attachment_image( absint( get_theme_mod('custom_logo') ), 'medium', false, array('class'=>'mhdn-brand-logo','alt'=>'','loading'=>'eager') ) : ''; ?>
                            <?php if ( $logo ) : echo $logo; else : // WordPress-generated attachment markup. ?>
                            <svg viewBox="0 0 32 32" focusable="false" fill="none"><path d="M7 10h18M7 16h18M7 22h13" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"/></svg>
                            <?php endif; ?>
                        </span>
                        <?php endif; ?>
                        <div class="mhdn-drawer__brand-copy">
                            <span class="mhdn-drawer__eyebrow"><?php echo esc_html( MHDN_I18n::get( 'navigation' ) ); ?></span>
                            <div id="<?php echo esc_attr( $root_id . '-dialog-title' ); ?>" class="mhdn-drawer__brand"><?php echo esc_html( $title ); ?></div>
                        </div>
                    </div>
                    <button type="button" class="mhdn-close" data-mhdn-close aria-label="<?php echo esc_attr( MHDN_I18n::get( 'close' ) ); ?>">
                        <span class="mhdn-close__icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" focusable="false"><path d="M6.7 5.3 12 10.6l5.3-5.3 1.4 1.4-5.3 5.3 5.3 5.3-1.4 1.4-5.3-5.3-5.3 5.3-1.4-1.4 5.3-5.3-5.3-5.3z"/></svg>
                        </span>
                    </button>
                </div>

                <div class="mhdn-panels" data-mhdn-panels>
                    <?php
                    $this->render_panel( 0, 'root', $title, '' );
                    foreach ( $this->items as $item ) {
                        $id = (int) $item->ID;
                        if ( empty( $this->children[ $id ] ) ) {
                            continue;
                        }
                        $parent_panel = (int) $item->menu_item_parent === 0 ? 'root' : 'item-' . (int) $item->menu_item_parent;
                        $this->render_panel( $id, 'item-' . $id, $item->title, $parent_panel );
                    }
                    ?>
                </div>

                <?php $this->render_utility_footer(); ?>
            </aside>
        </div>
        <?php
        return ob_get_clean();
    }

    private function normalize_items( $items ) {
        $out = array();
        $seen = array();
        foreach ( (array) $items as $item ) {
            if ( ! is_object( $item ) || ! isset( $item->ID ) || ! is_scalar( $item->ID ) ) { continue; }
            $id = (int) $item->ID;
            if ( $id <= 0 || isset( $seen[ $id ] ) ) { continue; }
            $seen[ $id ] = true;
            $item = clone $item;
            $item->ID = $id;
            foreach ( array( 'menu_order', 'menu_item_parent', 'object_id' ) as $field ) {
                $item->$field = isset( $item->$field ) && is_scalar( $item->$field ) ? max( 0, (int) $item->$field ) : 0;
            }
            foreach ( array( 'title', 'url', 'attr_title', 'target', 'xfn', 'type', 'object' ) as $field ) {
                $item->$field = isset( $item->$field ) && is_scalar( $item->$field ) ? (string) $item->$field : '';
            }
            $item->classes = $this->sanitize_class_list( $item->classes ?? array() );
            $out[] = $item;
        }
        return $out;
    }

    /**
     * Add the two classes DrillNav actually needs: current-menu-item and
     * current-menu-ancestor. This intentionally avoids WordPress' private
     * _wp_menu_item_classes_by_context() helper.
     */
    private function apply_current_context_classes( &$items ) {
        $by_id       = array();
        $current_ids = array();
        $queried     = get_queried_object();
        $queried_id  = (int) get_queried_object_id();
        $current_url = $this->current_request_url();

        foreach ( $items as $item ) {
            if ( ! is_object( $item ) || empty( $item->ID ) ) {
                continue;
            }

            $id = (int) $item->ID;
            $by_id[ $id ] = $item;
            $classes = array_values( array_filter( (array) $item->classes ) );
            $match   = false;

            if ( $queried_id && $queried instanceof WP_Post && 'post_type' === $item->type
                && (int) $item->object_id === $queried_id && (string) $item->object === (string) $queried->post_type ) {
                $match = true;
            } elseif ( $queried && is_a( $queried, 'WP_Term' ) && 'taxonomy' === $item->type ) {
                $match = (int) $item->object_id === (int) $queried->term_id && (string) $item->object === (string) $queried->taxonomy;
            }

            if ( ! $match && $current_url && $this->is_real_url( $item->url ) ) {
                $match = $this->urls_match( $item->url, $current_url );
            }

            if ( $match ) {
                $classes[] = 'current-menu-item';
                $current_ids[ $id ] = true;
            }

            $item->classes = array_values( array_unique( $classes ) );
        }

        foreach ( array_keys( $current_ids ) as $current_id ) {
            $parent = isset( $by_id[ $current_id ] ) ? (int) $by_id[ $current_id ]->menu_item_parent : 0;
            $guard  = 0;
            while ( $parent && isset( $by_id[ $parent ] ) && $guard < 40 ) {
                $classes = array_values( array_filter( (array) $by_id[ $parent ]->classes ) );
                $classes[] = 'current-menu-ancestor';
                $by_id[ $parent ]->classes = array_values( array_unique( $classes ) );
                $parent = (int) $by_id[ $parent ]->menu_item_parent;
                $guard++;
            }
        }
    }

    private function current_request_url() {
        $home = wp_parse_url( home_url( '/' ) );
        if ( empty( $home['host'] ) ) {
            return '';
        }
        $scheme = ! empty( $home['scheme'] ) ? $home['scheme'] : ( is_ssl() ? 'https' : 'http' );
        $port   = ! empty( $home['port'] ) ? ':' . (int) $home['port'] : '';
        $uri    = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/';
        return $scheme . '://' . $home['host'] . $port . $uri;
    }

    private function urls_match( $a, $b ) {
        $a = $this->normalize_url_for_compare( $a );
        $b = $this->normalize_url_for_compare( $b );
        return $a && $b && $a === $b;
    }

    private function normalize_url_for_compare( $url ) {
        $url = html_entity_decode( trim( (string) $url ), ENT_QUOTES, 'UTF-8' );
        if ( ! $url ) {
            return '';
        }

        $parts = wp_parse_url( $url );
        if ( false === $parts ) {
            return '';
        }

        $host = isset( $parts['host'] ) ? strtolower( $parts['host'] ) : '';
        $port = isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '';
        $path = isset( $parts['path'] ) ? rawurldecode( $parts['path'] ) : '/';
        $path = '/' === $path ? '/' : untrailingslashit( $path );
        $query = isset( $parts['query'] ) && '' !== $parts['query'] ? '?' . $parts['query'] : '';

        if ( ! $host ) {
            $home = wp_parse_url( home_url( '/' ) );
            $host = ! empty( $home['host'] ) ? strtolower( $home['host'] ) : '';
            $port = ! empty( $home['port'] ) ? ':' . (int) $home['port'] : '';
        }

        return $host . $port . $path . $query;
    }

    private function render_panel( $parent_item_id, $panel_id, $title, $parent_panel ) {
        $root_id        = 'mh-universal-mhdn-main-menu';
        $is_root        = 'root' === $panel_id;
        $panel_dom_id   = $root_id . '-panel-' . $panel_id;
        $panel_key      = $is_root ? 'root' : $this->panel_key( $this->items_by_id[ $parent_item_id ] );
        $classes        = 'mhdn-panel' . ( $is_root ? ' is-active' : '' );
        $aria_hidden    = $is_root ? 'false' : 'true';
        $current_parent = $parent_item_id && isset( $this->items_by_id[ $parent_item_id ] ) ? $this->items_by_id[ $parent_item_id ] : null;
        $panel_items    = isset( $this->children[ $parent_item_id ] ) ? $this->children[ $parent_item_id ] : array();
        ?>
        <section
            id="<?php echo esc_attr( $panel_dom_id ); ?>"
            class="<?php echo esc_attr( $classes ); ?>"
            data-panel-id="<?php echo esc_attr( $panel_id ); ?>"
            data-panel-key="<?php echo esc_attr( $panel_key ); ?>"
            data-parent-panel="<?php echo esc_attr( $parent_panel ); ?>"
            aria-hidden="<?php echo esc_attr( $aria_hidden ); ?>"
            <?php echo $is_root ? '' : 'inert'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
        >
            <?php if ( $this->lazy_panels && ! $is_root ) : ?><template data-mhdn-panel-content><?php endif; ?>
            <div class="mhdn-panel__header">
                <?php if ( ! $is_root ) : ?>
                    <button type="button" class="mhdn-back" data-mhdn-back aria-label="<?php echo esc_attr( MHDN_I18n::get( 'back' ) ); ?>">
                        <span class="mhdn-back__icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" focusable="false"><path d="m9.3 5.3 1.4-1.4 8.1 8.1-8.1 8.1-1.4-1.4 6.7-6.7z"/></svg>
                        </span>
                        <span class="mhdn-back__label"><?php echo esc_html( MHDN_I18n::get( 'back' ) ); ?></span>
                    </button>
                <?php else : ?>
                    <span class="mhdn-panel__eyebrow"><?php echo esc_html( MHDN_I18n::get( 'navigation' ) ); ?></span>
                <?php endif; ?>
                <div class="mhdn-panel__headline">
                    <p class="mhdn-panel__title"><?php echo esc_html( wp_strip_all_tags( (string) $title ) ); ?></p>
                    <span class="mhdn-panel__count"><?php echo esc_html( number_format_i18n( count( $panel_items ) ) ); ?> <?php echo esc_html( MHDN_I18n::get( 'options' ) ); ?></span>
                </div>
            </div>

            <?php if ( $current_parent && $this->is_real_url( $current_parent->url ) ) : ?>
                <?php
                $depth     = $this->item_depth( $current_parent );
                $item_args = $this->filtered_item_args( $current_parent, $depth );
                $item_title = $this->filtered_item_title( $current_parent, $item_args, $depth );
                echo $this->render_link_open( $current_parent, 'mhdn-view-all', in_array( 'current-menu-item', (array) $current_parent->classes, true ), $item_args, $depth ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                ?>
                    <span><?php echo esc_html( MHDN_I18n::get( 'view_all' ) ); ?> <?php echo wp_kses_post( $item_title ); ?></span>
                    <span class="mhdn-view-all__arrow" aria-hidden="true">←</span>
                </a>
            <?php endif; ?>

            <ul class="mhdn-list" role="list">
                <?php
                foreach ( $panel_items as $item ) {
                    $this->render_item( $item );
                }
                ?>
            </ul>
            <?php if ( $this->lazy_panels && ! $is_root ) : ?></template><?php endif; ?>
        </section>
        <?php
    }

    private function render_item( $item ) {
        $id             = (int) $item->ID;
        $has_children   = ! empty( $this->children[ $id ] );
        $classes_raw    = (array) $item->classes;
        $is_current     = in_array( 'current-menu-item', $classes_raw, true ) || in_array( 'current-menu-ancestor', $classes_raw, true );
        $is_current_item= in_array( 'current-menu-item', $classes_raw, true );
        $category_meta  = $this->category_meta( $item );
        $depth          = $this->item_depth( $item );
        $item_args      = $this->filtered_item_args( $item, $depth );
        $item_title     = $this->filtered_item_title( $item, $item_args, $depth );

        $classes = array_merge( array( 'mhdn-item' ), $classes_raw );
        if ( $is_current ) {
            $classes[] = 'is-current';
        }
        $classes = $this->standard_menu ? apply_filters( 'nav_menu_css_class', array_filter( $classes ), $item, $item_args, $depth ) : $classes;
        $classes = $this->sanitize_class_list( $classes );

        $li_id = $this->standard_menu ? apply_filters( 'nav_menu_item_id', 'menu-item-' . $id, $item, $item_args, $depth ) : 'menu-item-' . $id;
        // The same menu may also appear in the theme header: never duplicate its DOM IDs.
        $li_id = is_scalar( $li_id ) ? sanitize_html_class( (string) $li_id ) . '-mhdn-mobile' : '';
        ?>
        <li<?php echo $li_id ? ' id="' . esc_attr( $li_id ) . '"' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>">
            <?php if ( $has_children ) : ?>
                <button
                    type="button"
                    class="mhdn-row mhdn-row--drill"
                    data-mhdn-open-panel="item-<?php echo esc_attr( $id ); ?>"
                    aria-expanded="false"
                    aria-controls="mh-universal-mhdn-main-menu-panel-item-<?php echo esc_attr( $id ); ?>"
                    <?php echo ! empty( $item->attr_title ) ? ' title="' . esc_attr( $item->attr_title ) . '"' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                >
                    <?php $this->render_item_media( $category_meta ); ?>
                    <span class="mhdn-row__body">
                        <span class="mhdn-row__title"><?php echo wp_kses_post( $item_title ); ?></span>
                        <?php $this->render_count( $category_meta ); ?>
                    </span>
                    <span class="mhdn-row__arrow-wrap" aria-hidden="true"><svg class="mhdn-row__arrow" viewBox="0 0 24 24" focusable="false"><path d="m9.3 5.3 1.4-1.4 8.1 8.1-8.1 8.1-1.4-1.4 6.7-6.7z"/></svg></span>
                </button>
            <?php else : ?>
                <?php echo $this->render_link_open( $item, 'mhdn-row mhdn-row--link', $is_current_item, $item_args, $depth ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    <?php $this->render_item_media( $category_meta ); ?>
                    <span class="mhdn-row__body">
                        <span class="mhdn-row__title"><?php echo wp_kses_post( $item_title ); ?></span>
                        <?php $this->render_count( $category_meta ); ?>
                    </span>
                </a>
            <?php endif; ?>
        </li>
        <?php
    }

    private function filtered_item_args( $item, $depth ) {
        $args = clone $this->menu_args;
        if ( ! $this->standard_menu ) { return $args; }
        $filtered = apply_filters( 'nav_menu_item_args', $args, $item, $depth );
        return is_object( $filtered ) ? $filtered : $args;
    }

    private function filtered_item_title( $item, $item_args, $depth ) {
        $title = $this->standard_menu ? apply_filters( 'nav_menu_item_title', $item->title, $item, $item_args, $depth ) : $item->title;
        if ( ! is_scalar( $title ) ) {
            $title = $item->title;
        }
        return (string) $title;
    }

    private function sanitize_class_list( $classes ) {
        $out = array();
        foreach ( (array) $classes as $class ) {
            if ( ! is_scalar( $class ) ) {
                continue;
            }
            $class = sanitize_html_class( (string) $class );
            if ( $class ) {
                $out[] = $class;
            }
        }
        return array_values( array_unique( $out ) );
    }

    private function render_link_open( $item, $required_classes, $is_current, $item_args = null, $depth = null ) {
        if ( null === $depth ) {
            $depth = $this->item_depth( $item );
        }
        if ( ! is_object( $item_args ) ) {
            $item_args = $this->filtered_item_args( $item, $depth );
        }

        $atts = array(
            'href' => $item->url,
        );
        if ( ! empty( $item->target ) ) {
            $atts['target'] = $item->target;
        }
        if ( ! empty( $item->xfn ) ) {
            $atts['rel'] = $item->xfn;
        }
        if ( '_blank' === $item->target ) {
            $atts['rel'] = trim( ( isset( $atts['rel'] ) ? $atts['rel'] . ' ' : '' ) . 'noopener' );
        }
        if ( ! empty( $item->attr_title ) ) {
            $atts['title'] = $item->attr_title;
        }
        if ( $is_current ) {
            $atts['aria-current'] = 'page';
        }
        $atts['class'] = $required_classes;

        if ( $this->standard_menu ) { $atts = apply_filters( 'nav_menu_link_attributes', $atts, $item, $item_args, $depth ); }
        $atts = is_array( $atts ) ? $atts : array();

        $filtered_classes = array();
        if ( isset( $atts['class'] ) && is_scalar( $atts['class'] ) ) {
            $filtered_classes = preg_split( '/\s+/', trim( (string) $atts['class'] ) );
        }
        $required = preg_split( '/\s+/', trim( $required_classes ) );
        $atts['class'] = implode( ' ', $this->sanitize_class_list( array_merge( (array) $required, (array) $filtered_classes ) ) );

        $attributes = '';
        foreach ( $atts as $name => $value ) {
            if ( null === $value || false === $value || '' === $value || ! is_scalar( $value ) ) {
                continue;
            }

            $name = sanitize_key( $name );
            if ( ! $name || 0 === strpos( $name, 'on' ) ) {
                continue;
            }

            $escaped = 'href' === $name ? esc_url( (string) $value ) : esc_attr( (string) $value );
            if ( 'href' === $name && '' === $escaped ) {
                continue;
            }
            $attributes .= ' ' . $name . '="' . $escaped . '"';
        }

        return '<a' . $attributes . '>';
    }

    private function item_depth( $item ) {
        $id = (int) $item->ID;
        if ( isset( $this->depth_cache[ $id ] ) ) { return $this->depth_cache[ $id ]; }
        $chain = array();
        $cursor = $id;
        while ( $cursor && isset( $this->items_by_id[ $cursor ] ) && ! isset( $this->depth_cache[ $cursor ] ) ) {
            if ( isset( $chain[ $cursor ] ) ) { break; }
            $chain[ $cursor ] = true;
            $cursor = (int) $this->items_by_id[ $cursor ]->menu_item_parent;
        }
        $depth = isset( $this->depth_cache[ $cursor ] ) ? $this->depth_cache[ $cursor ] : -1;
        foreach ( array_reverse( array_keys( $chain ) ) as $node_id ) { $this->depth_cache[ $node_id ] = ++$depth; }
        return $this->depth_cache[ $id ] ?? 0;
    }

    private function render_item_media( $meta ) {
        if ( empty( $this->settings['show_category_image'] ) || empty( $meta['image_id'] ) ) {
            return;
        }
        $image = wp_get_attachment_image(
            (int) $meta['image_id'],
            array( 56, 56 ),
            false,
            array(
                'class'   => 'mhdn-row__thumb',
                'loading' => 'lazy',
                'alt'     => '',
            )
        );
        if ( $image ) {
            echo $image; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        }
    }

    private function render_count( $meta ) {
        if ( empty( $this->settings['show_category_count'] ) || ! isset( $meta['count'] ) ) {
            return;
        }
        echo '<span class="mhdn-row__count">' . esc_html( number_format_i18n( (int) $meta['count'] ) ) . '</span>';
    }

    /** Batch prime only data needed by the configured rendering options. */
    private function prime_category_data() {
        $images = ! empty( $this->settings['show_category_image'] );
        if ( ! $images && empty( $this->settings['show_category_count'] ) && empty( $this->settings['hide_empty_categories'] ) ) { return; }
        $groups = array();
        foreach ( $this->items as $item ) {
            if ( 'taxonomy' !== $item->type || ! $item->object_id || ! $item->object ) { continue; }
            $groups[ $item->object ][ (int) $item->object_id ] = (int) $item->object_id;
        }
        foreach ( $groups as $taxonomy => $ids ) {
            // Use core's object cache; avoid a second query for already primed terms.
            $missing = array_values( array_filter( $ids, static function( $id ) { return false === wp_cache_get( $id, 'terms' ); } ) );
            foreach ( array_chunk( $missing, 200 ) as $chunk ) {
                get_terms( array( 'taxonomy'=>$taxonomy, 'include'=>$chunk, 'hide_empty'=>false, 'hierarchical'=>false, 'update_term_meta_cache'=>false ) );
            }
        }
        if ( ! $images || empty( $groups['product_cat'] ) ) { return; }
        $ids = array_values( $groups['product_cat'] );
        $attachments = array();
        foreach ( array_chunk( $ids, 200 ) as $chunk ) {
            update_meta_cache( 'term', $chunk );
            foreach ( $chunk as $id ) {
                $image = (int) get_term_meta( $id, 'thumbnail_id', true );
                if ( $image > 0 ) { $attachments[$image] = $image; }
            }
        }
        foreach ( array_chunk( $attachments, 200 ) as $chunk ) {
            $missing = array_values( array_filter( $chunk, static function( $id ) { return false === wp_cache_get( $id, 'posts' ); } ) );
            if ( $missing ) {
                get_posts( array( 'post_type'=>'attachment', 'post_status'=>'inherit', 'post__in'=>$missing, 'posts_per_page'=>count($missing), 'update_post_meta_cache'=>false, 'update_post_term_cache'=>false, 'suppress_filters'=>false ) );
            }
            update_meta_cache( 'post', $chunk );
        }
    }

    private function category_meta( $item ) {
        if ( empty( $this->settings['show_category_count'] ) && empty( $this->settings['show_category_image'] ) ) {
            return array();
        }
        if ( 'taxonomy' !== $item->type || empty( $item->object ) ) {
            return array();
        }

        $term = $this->get_taxonomy_term( (int) $item->object_id, (string) $item->object );
        if ( ! $term ) {
            return array();
        }

        $out = array();
        if ( ! empty( $this->settings['show_category_count'] ) ) {
            $out['count'] = (int) $term->count;
        }
        if ( ! empty( $this->settings['show_category_image'] ) && 'product_cat' === $item->object ) {
            $out['image_id'] = (int) get_term_meta( $term->term_id, 'thumbnail_id', true );
        }
        return $out;
    }

    private function get_taxonomy_term( $term_id, $taxonomy ) {
        $term_id = (int) $term_id;
        $key = sanitize_key( $taxonomy ) . ':' . $term_id;
        if ( array_key_exists( $key, $this->term_cache ) ) {
            return $this->term_cache[ $key ];
        }
        $term = get_term( $term_id, $taxonomy );
        if ( ! $term || is_wp_error( $term ) ) {
            $this->term_cache[ $key ] = false;
            return false;
        }
        $this->term_cache[ $key ] = $term;
        return $term;
    }

    private function apply_visibility_rules() {
        // Prune invalid/empty leaves upward using a queue, not repeated full
        // scans. This also handles valid trees deeper than the former 30 passes.
        $remaining = array();
        $queue = array();
        $hidden = array();
        foreach ( $this->items as $item ) {
            $id = (int) $item->ID;
            $remaining[ $id ] = count( $this->children[ $id ] ?? array() );
            if ( 0 === $remaining[ $id ] ) { $queue[] = $id; }
        }
        for ( $offset = 0; $offset < count( $queue ); $offset++ ) {
            $id = $queue[ $offset ];
            $item = $this->items_by_id[ $id ];
            $hide = ! $this->is_real_url( $item->url ?? '' );
            if ( ! $hide && ! empty( $this->settings['hide_empty_categories'] ) && 'taxonomy' === $item->type && $item->object ) {
                $term = $this->get_taxonomy_term( (int) $item->object_id, (string) $item->object );
                $hide = $term && 0 === (int) $term->count;
            }
            if ( ! $hide ) { continue; }
            $hidden[ $id ] = true;
            $parent = (int) $item->menu_item_parent;
            if ( $parent && isset( $remaining[ $parent ] ) && 0 === --$remaining[ $parent ] ) { $queue[] = $parent; }
        }
        if ( ! $hidden ) { return; }
        foreach ( $this->children as $parent => $children ) {
            $this->children[ $parent ] = array_values( array_filter( $children, static function ( $item ) use ( $hidden ) {
                return ! isset( $hidden[ (int) $item->ID ] );
            } ) );
        }
        $this->items = array_values( array_filter( $this->items, static function ( $item ) use ( $hidden ) {
            return ! isset( $hidden[ (int) $item->ID ] );
        } ) );
    }

    private function render_utility_footer() {
        $show_account = ! empty( $this->settings['show_footer_account'] );
        $show_cart    = ! empty( $this->settings['show_footer_cart'] );
        if ( ! $show_account && ! $show_cart ) {
            return;
        }

        $account_url = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : wp_login_url();
        $cart_url    = function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : '';
        $cart_count  = 0;
        if ( function_exists( 'WC' ) && WC() && WC()->cart ) {
            $cart_count = (int) WC()->cart->get_cart_contents_count();
        }
        ?>
        <div class="mhdn-utilities">
            <?php if ( $show_account && $account_url ) : ?>
                <a class="mhdn-utility" href="<?php echo esc_url( $account_url ); ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="3.2"/><path d="M5.7 20v-1.5a6.3 6.3 0 0 1 12.6 0V20"/></svg><span><?php echo esc_html( MHDN_I18n::get( 'account' ) ); ?></span></a>
            <?php endif; ?>
            <?php if ( $show_cart && $cart_url ) : ?>
                <a class="mhdn-utility" href="<?php echo esc_url( $cart_url ); ?>">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 4h2l2.2 10.2a2 2 0 0 0 2 1.6h8.6a2 2 0 0 0 1.9-1.5L21 8H6"/><circle cx="10" cy="20" r="1"/><circle cx="18" cy="20" r="1"/></svg>
                    <span><?php echo esc_html( MHDN_I18n::get( 'cart' ) ); ?></span>
                    <span class="mhdn-cart-count" data-mhdn-cart-count><?php echo esc_html( number_format_i18n( $cart_count ) ); ?></span>
                </a>
            <?php endif; ?>
        </div>
        <?php
    }

    private function is_real_url( $url ) {
        $url = trim( (string) $url );
        // esc_url() rejects javascript:, data: and other dangerous schemes.
        // A bare # is only a placeholder and should not be rendered as a link.
        return '' !== $url && '#' !== $url && '' !== esc_url( $url );
    }

    private function resolved_side() {
        $side = isset( $this->settings['drawer_side'] ) ? $this->settings['drawer_side'] : 'auto';
        if ( 'left' === $side || 'right' === $side ) {
            return $side;
        }
        return is_rtl() ? 'right' : 'left';
    }

    private function panel_key( $item ) {
        if ( ! $item ) { return ''; }
        if ( 'taxonomy' === ( $item->type ?? '' ) && ! empty( $item->object_id ) ) {
            return sanitize_key( $item->object ) . '-' . (int) $item->object_id;
        }
        return 'item-' . (int) $item->ID;
    }
}
