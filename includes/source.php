<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Strictly read-only menu and taxonomy adapters. */
final class MHDN_Source {
    private static $menu_cache = array();
    private static $was_truncated = false;
    private static $resolved_cache = array();
    private static $block_cache = array();

    /** True when the current taxonomy source has more terms than the safe limit. */
    public static function was_truncated() {
        return self::$was_truncated;
    }

    public static function taxonomy_limit( $settings ) {
        return max( 100, min( 2500, absint( $settings['taxonomy_limit'] ?? 600 ) ) );
    }
    public static function menu_items( $id ) {
        $id = absint( $id );
        $key = self::context_key() . ':' . $id;
        if ( ! array_key_exists( $key, self::$menu_cache ) ) {
            $items = wp_get_nav_menu_items( $id, array( 'update_post_term_cache'=>false ) );
            self::$menu_cache[ $key ] = is_array( $items ) ? $items : array();
        }
        return self::$menu_cache[ $key ];
    }
    public static function taxonomies() {
        $tax = get_taxonomies( array( 'public'=>true, 'hierarchical'=>true ), 'objects' );
        foreach ( $tax as $key => $object ) {
            if ( empty( $object->show_ui ) || in_array( $key, array( 'nav_menu','link_category','post_format' ), true ) ) { unset( $tax[ $key ] ); }
        }
        return $tax;
    }
    public static function block_navigations() {
        // Block themes store reusable navigations in published wp_navigation posts.
        if ( ! post_type_exists( 'wp_navigation' ) ) { return array(); }
        $posts = get_posts( array(
            'post_type' => 'wp_navigation', 'post_status' => 'publish',
            'posts_per_page' => 50, 'orderby' => 'modified', 'order' => 'DESC',
            'suppress_filters' => false,
        ) );
        return is_array( $posts ) ? $posts : array();
    }
    public static function options() {
        $out = array( 'auto' => 'Auto (mobile / primary menu)' );
        foreach ( (array) wp_get_nav_menus() as $menu ) {
            if ( is_object( $menu ) && isset( $menu->term_id ) ) { $out[ 'menu:' . (int) $menu->term_id ] = 'Menu: ' . $menu->name; }
        }
        foreach ( self::block_navigations() as $nav ) {
            if ( isset( $nav->ID ) ) { $out[ 'block:' . (int) $nav->ID ] = 'Navigation block: ' . ( isset( $nav->post_title ) ? $nav->post_title : $nav->ID ); }
        }
        foreach ( self::taxonomies() as $name => $taxonomy ) { $out[ 'taxonomy:' . $name ] = 'Category tree: ' . $taxonomy->labels->name; }
        return $out;
    }
    private static function context_key() {
        return (int) get_current_blog_id() . ':' . determine_locale();
    }
    public static function resolve( $source ) {
        $source = (string) $source;
        $key = self::context_key() . ':' . $source;
        if ( ! array_key_exists( $key, self::$resolved_cache ) ) {
            self::$resolved_cache[$key] = self::resolve_uncached( $source );
        }
        return self::$resolved_cache[$key];
    }
    private static function resolve_uncached( $source ) {
        if ( 'auto' !== $source ) {
            // Do not query all menus and all navigation posts for an explicit source.
            if ( preg_match( '/^menu:([1-9][0-9]*)$/D', $source, $match ) ) {
                return wp_get_nav_menu_object( (int) $match[1] ) ? $source : '';
            }
            if ( preg_match( '/^block:([1-9][0-9]*)$/D', $source, $match ) ) {
                $post = get_post( (int) $match[1] );
                return $post && 'wp_navigation' === $post->post_type && 'publish' === $post->post_status ? $source : '';
            }
            if ( 0 === strpos( $source, 'taxonomy:' ) ) {
                $tax = substr( $source, 9 );
                return isset( self::taxonomies()[ $tax ] ) ? $source : '';
            }
            return '';
        }
        $locations = (array) get_nav_menu_locations();
        foreach ( array( 'mobile','mobile-menu','mobile_menu','header-mobile','primary','primary-menu','main','header','menu-1' ) as $slug ) {
            if ( ! empty( $locations[ $slug ] ) && self::menu_items( $locations[ $slug ] ) ) { return 'menu:' . (int) $locations[ $slug ]; }
        }
        foreach ( $locations as $id ) { if ( $id && self::menu_items( $id ) ) { return 'menu:' . (int) $id; } }
        foreach ( (array) wp_get_nav_menus() as $menu ) {
            if ( is_object( $menu ) && ! empty( $menu->term_id ) && self::menu_items( $menu->term_id ) ) { return 'menu:' . (int) $menu->term_id; }
        }
        foreach ( self::block_navigations() as $nav ) {
            if ( ! empty( $nav->ID ) && ! empty( $nav->post_content ) && self::block_items( $nav->post_content ) ) { return 'block:' . (int) $nav->ID; }
        }
        $tax = self::taxonomies();
        foreach ( array( 'product_cat','category' ) as $slug ) {
            if ( ! isset( $tax[ $slug ] ) ) { continue; }
            $found = get_terms( array( 'taxonomy'=>$slug, 'hide_empty'=>false, 'number'=>1 ) );
            if ( ! is_wp_error( $found ) && ! empty( $found ) ) { return 'taxonomy:' . $slug; }
        }
        return '';
    }
    public static function menu_object( $settings ) {
        $source = self::resolve( $settings['source'] ?? 'auto' );
        if ( ! $source ) { return false; }
        if ( 0 === strpos( $source, 'menu:' ) ) { return wp_get_nav_menu_object( (int) substr( $source, 5 ) ); }
        if ( 0 === strpos( $source, 'block:' ) ) {
            $post = get_post( (int) substr( $source, 6 ) );
            return $post && 'wp_navigation' === $post->post_type && 'publish' === $post->post_status
                ? (object) array( 'term_id' => 0, 'name' => $post->post_title ) : false;
        }
        return (object) array( 'term_id'=>0, 'name'=>'Category tree' );
    }
    public static function items( $settings ) {
        self::$was_truncated = false;
        $source = self::resolve( $settings['source'] ?? 'auto' );
        if ( ! $source ) { return array(); }
        if ( 0 === strpos( $source, 'menu:' ) ) {
            $menu_id = (int) substr( $source, 5 );
            $items = self::menu_items( $menu_id );
            if ( ! $items ) { return array(); }
            // The renderer invokes wp_nav_menu_objects once with full menu args.
            return $items;
        }
        if ( 0 === strpos( $source, 'block:' ) ) {
            $post = get_post( (int) substr( $source, 6 ) );
            return $post && 'wp_navigation' === $post->post_type && 'publish' === $post->post_status
                ? self::block_items( $post->post_content ) : array();
        }
        $taxonomy = substr( $source, 9 );
        if ( ! isset( self::taxonomies()[ $taxonomy ] ) ) { return array(); }
        $limit = self::taxonomy_limit( $settings );
        // A hard bound prevents a large product catalogue from adding thousands
        // of hidden panels to every page and exhausting PHP memory. One extra
        // term is fetched to detect truncation reliably without a COUNT query.
        $terms = get_terms( array(
            'taxonomy' => $taxonomy,
            'hide_empty' => ! empty( $settings['hide_empty_categories'] ),
            'orderby' => 'name', 'order' => 'ASC',
            'number' => $limit + 1,
            'hierarchical' => false,
            'pad_counts' => false,
        ) );
        if ( ! is_array( $terms ) || is_wp_error( $terms ) ) { return array(); }
        if ( count( $terms ) > $limit ) {
            self::$was_truncated = true;
            $terms = array_slice( $terms, 0, $limit );
        }
        $items = array();
        $valid = array();
        $order = 0;
        foreach ( $terms as $term ) {
            if ( ! is_object( $term ) || empty( $term->term_id ) ) { continue; }
            $link = get_term_link( $term );
            if ( is_wp_error( $link ) ) { continue; }
            $id = 100000000 + (int) $term->term_id;
            $item = (object) array(
                'ID'=>$id, 'menu_item_parent'=>(int) $term->parent ? 100000000 + (int) $term->parent : 0,
                'menu_order'=>++$order, 'title'=>$term->name, 'url'=>$link, 'attr_title'=>'',
                'target'=>'','xfn'=>'', 'classes'=>array(), 'object_id'=>$term->term_id,
                'object'=>$taxonomy, 'type'=>'taxonomy',
            );
            $items[] = $item;
            $valid[ $id ] = true;
        }
        foreach ( $items as $item ) {
            if ( $item->menu_item_parent && ! isset( $valid[ $item->menu_item_parent ] ) ) { $item->menu_item_parent = 0; }
        }
        return $items;
    }
    /** Convert a standard Gutenberg Navigation block into virtual menu items. */
    public static function block_items( $content ) {
        if ( ! function_exists( 'parse_blocks' ) || ! is_string( $content ) || '' === $content ) { return array(); }
        $blocks = self::parsed_structure( $content );
        if ( ! is_array( $blocks ) ) { return array(); }
        $items = array();
        $sequence = 0;
        self::append_blocks( $blocks, 0, $items, $sequence );
        return $items;
    }
    /** Cache only serialized block syntax. Resolve post/term URLs and labels anew. */
    private static function parsed_structure( $content ) {
        // Custom parser callbacks may be context-dependent; never reuse those results.
        if ( has_filter( 'block_parser_class' ) || strlen( $content ) > 262144 ) { return parse_blocks( $content ); }
        global $wp_version;
        $key = 'parse-v1:' . hash( 'sha256', (string) $wp_version . "\0" . $content );
        if ( isset( self::$block_cache[$key] ) ) { return self::$block_cache[$key]; }
        $persistent = wp_using_ext_object_cache() && apply_filters( 'mhdn_cache_block_structure', true );
        if ( $persistent ) {
            $cached = wp_cache_get( $key, 'mhdn_structure' );
            if ( is_array( $cached ) ) { return self::$block_cache[$key] = $cached; }
        }
        $parsed = parse_blocks( $content );
        if ( is_array( $parsed ) ) {
            self::$block_cache[$key] = $parsed;
            // Content-addressed keys invalidate on edits automatically. Old keys expire;
            // no database transient, global cache flush, or per-user HTML is involved.
            if ( $persistent && strlen( serialize( $parsed ) ) <= 524288 ) { wp_cache_set( $key, $parsed, 'mhdn_structure', 3600 ); }
        }
        return $parsed;
    }
    private static function append_blocks( $blocks, $parent_id, &$items, &$sequence, $depth = 0 ) {
        // Bound malformed deeply nested wrapper blocks even when they contain
        // no menu links and therefore do not advance the item counter.
        if ( $depth > 64 ) { return; }
        foreach ( (array) $blocks as $block ) {
            if ( ! is_array( $block ) || $sequence >= 500 ) { break; }
            $name = isset( $block['blockName'] ) ? $block['blockName'] : '';
            $attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();
            $children = isset( $block['innerBlocks'] ) ? $block['innerBlocks'] : array();
            if ( 'core/navigation-link' === $name || 'core/navigation-submenu' === $name || 'core/home-link' === $name ) {
                $is_home   = 'core/home-link' === $name;
                $kind      = isset( $attrs['kind'] ) ? $attrs['kind'] : 'custom';
                $object_id = ! empty( $attrs['id'] ) ? absint( $attrs['id'] ) : 0;
                $object    = isset( $attrs['type'] ) ? sanitize_key( $attrs['type'] ) : '';
                $type      = 'taxonomy' === $kind ? 'taxonomy' : ( 'post-type' === $kind ? 'post_type' : 'custom' );
                $url       = isset( $attrs['url'] ) && is_string( $attrs['url'] ) ? trim( $attrs['url'] ) : '';
                if ( $is_home ) { $url = home_url( '/' ); }
                // Reference-based navigation links may omit their URL. Resolve
                // post/term links read-only, just as WordPress Navigation does.
                if ( '' === $url && $object_id && 'post_type' === $type ) {
                    $permalink = get_permalink( $object_id );
                    $url = is_string( $permalink ) ? $permalink : '';
                } elseif ( '' === $url && $object_id && 'taxonomy' === $type && $object ) {
                    $term_url = get_term_link( $object_id, $object );
                    $url = ! is_wp_error( $term_url ) && is_string( $term_url ) ? $term_url : '';
                }
                $label = isset( $attrs['label'] ) && is_string( $attrs['label'] ) ? $attrs['label'] : '';
                if ( '' === trim( wp_strip_all_tags( $label ) ) ) {
                    if ( $is_home ) {
                        $label = __( 'Home', 'mh-universal-drillnav' );
                    } elseif ( $object_id && 'post_type' === $type ) {
                        $label = get_the_title( $object_id );
                    } elseif ( $object_id && 'taxonomy' === $type && $object ) {
                        $term = get_term( $object_id, $object );
                        $label = $term && ! is_wp_error( $term ) ? $term->name : '';
                    }
                    if ( ! is_scalar( $label ) || '' === trim( (string) $label ) ) {
                        $label = __( 'Link', 'mh-universal-drillnav' );
                    }
                }
                $id = 150000000 + ++$sequence;
                $items[] = (object) array(
                    'ID' => $id, 'menu_item_parent' => $parent_id, 'menu_order' => $sequence,
                    'title' => wp_strip_all_tags( $label ), 'url' => $url,
                    'attr_title' => isset( $attrs['description'] ) ? sanitize_text_field( $attrs['description'] ) : '',
                    'target' => ! empty( $attrs['opensInNewTab'] ) ? '_blank' : '',
                    'xfn' => isset( $attrs['rel'] ) ? sanitize_text_field( $attrs['rel'] ) : '',
                    'classes' => array(), 'object_id' => $object_id, 'object' => $object, 'type' => $type,
                );
                if ( $children ) { self::append_blocks( $children, $id, $items, $sequence, $depth + 1 ); }
            } elseif ( 'core/page-list' === $name ) {
                // Explicit page-list blocks are dynamic in WordPress. Materialize a
                // capped read-only snapshot; no generated menu items are persisted.
                if ( ! function_exists( 'get_pages' ) ) { continue; }
                $pages = get_pages( array( 'sort_column' => 'menu_order,post_title', 'hierarchical' => 0, 'number' => 250, 'post_status' => 'publish' ) );
                $mapped = array();
                $new_items = array();
                if ( ! is_array( $pages ) ) { continue; }
                foreach ( $pages as $page ) {
                    if ( $sequence >= 500 || ! is_object( $page ) || empty( $page->ID ) ) { break; }
                    $id = 150000000 + ++$sequence;
                    $mapped[ (int) $page->ID ] = $id;
                    $new_items[] = (object) array(
                        'ID' => $id, 'menu_item_parent' => $parent_id, 'menu_order' => $sequence,
                        'title' => $page->post_title, 'url' => get_permalink( $page->ID ),
                        'attr_title' => '', 'target' => '', 'xfn' => '', 'classes' => array(),
                        'object_id' => $page->ID, 'object' => 'page', 'type' => 'post_type',
                    );
                }
                $page_by_id = array();
                foreach ( $pages as $page ) { if ( is_object( $page ) && ! empty( $page->ID ) ) { $page_by_id[ (int) $page->ID ] = $page; } }
                foreach ( $new_items as $item ) {
                    $page = isset( $page_by_id[ (int) $item->object_id ] ) ? $page_by_id[ (int) $item->object_id ] : null;
                    if ( $page && ! empty( $page->post_parent ) && isset( $mapped[ (int) $page->post_parent ] ) ) {
                        $item->menu_item_parent = $mapped[ (int) $page->post_parent ];
                    }
                }
                $items = array_merge( $items, $new_items );
            } else {
                if ( $children ) { self::append_blocks( $children, $parent_id, $items, $sequence, $depth + 1 ); }
            }
        }
    }

}
