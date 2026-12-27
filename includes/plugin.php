<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class MHDN_Plugin {
    private static $instance;
    private $rendered = false;
    private $markup = null;

    public static function defaults() {
        return array(
            'enabled'=>1, 'source'=>'auto', 'menu_id'=>0, 'nav_title'=>'',
            'render_mode'=>'auto', 'observe_triggers'=>1, 'observer_scope'=>'document', 'overlay_blur'=>0,
            'trigger_mode'=>'floating', 'trigger_text'=>'', 'trigger_position'=>'auto', 'trigger_show_text'=>1,
            'breakpoint'=>1024, 'drawer_side'=>'auto', 'drawer_width'=>420, 'animation_duration'=>220,
            'overlay_close'=>1, 'escape_close'=>1, 'reset_on_close'=>1,
            'show_category_count'=>0, 'show_category_image'=>0, 'hide_empty_categories'=>0, 'taxonomy_limit'=>600,
            'show_footer_account'=>0, 'show_footer_cart'=>0,
            'accent_color'=>'#303B58', 'secondary_color'=>'#172133', 'surface_color'=>'#F5F7FA',
            'background_color'=>'#FFFFFF', 'text_color'=>'#172133',
            'design_preset'=>'card', 'row_radius'=>14, 'row_height'=>57, 'row_gap'=>8,
            'row_padding'=>13, 'font_size'=>14, 'font_weight'=>750, 'header_height'=>90,
            'icon_size'=>16, 'thumbnail_size'=>42, 'header_mark'=>'icon', 'show_root_heading'=>1,
            'show_panel_count'=>1, 'arrow_color'=>'',
        );
    }

    public static function settings() {
        $settings = get_option( 'mhdn_settings', array() );
        return wp_parse_args( is_array( $settings ) ? $settings : array(), self::defaults() );
    }

    public static function activate() {
        if ( false === get_option( 'mhdn_settings', false ) ) {
            add_option( 'mhdn_settings', self::defaults(), '', false );
        }
    }

    public static function instance() {
        if ( ! self::$instance ) { self::$instance = new self(); }
        return self::$instance;
    }

    private function __construct() {
        if ( is_admin() ) { new MHDN_Admin(); }
        add_action( 'wp_enqueue_scripts', array( $this,'enqueue' ) );
        add_action( 'wp_head', array( $this,'critical_css' ), 1 );
        add_action( 'wp_body_open', array( $this,'render_root' ), 5 );
        add_action( 'wp_footer', array( $this,'render_root_fallback' ), 1 );
        add_action( 'wp_footer', array( $this,'floating_trigger' ), 2 );
        add_shortcode( 'mh_drillnav', array( $this,'shortcode' ) );
        add_shortcode( 'mh_drillnav_trigger', array( $this,'shortcode' ) );
        add_filter( 'plugin_action_links_' . plugin_basename( MHDN_DIR . 'mh-universal-drillnav.php' ), array( $this,'settings_link' ) );
    }

    public function settings_link( $links ) {
        array_unshift( $links, '<a href="' . esc_url( admin_url( 'themes.php?page=mh-universal-drillnav' ) ) . '">' . esc_html__( 'Settings', 'mh-universal-drillnav' ) . '</a>' );
        return $links;
    }

    private function markup() {
        if ( null === $this->markup ) {
            $s = self::settings();
            $this->markup = empty( $s['enabled'] ) ? '' : ( new MHDN_Renderer( $s ) )->render();
        }
        return $this->markup;
    }

    private function ready() {
        // A public filter can opt specific templates out without device sniffing.
        return ! is_admin() && (bool) apply_filters( 'mhdn_should_render', true ) && '' !== $this->markup();
    }

    public function enqueue() {
        if ( ! $this->ready() ) { return; }
        wp_enqueue_style( 'mhdn-style', MHDN_URL . 'assets/css/drillnav.css', array(), MHDN_VERSION );
        // WP 6.3+ understands strategies; retain the 6.1/6.2 footer fallback.
        global $wp_version;
        $script_args = version_compare( (string) $wp_version, '6.3', '>=' )
            ? array( 'in_footer' => true, 'strategy' => 'defer' ) : true;
        wp_enqueue_script( 'mhdn-script', MHDN_URL . 'assets/js/drillnav.js', array(), MHDN_VERSION, $script_args );
        wp_add_inline_style( 'mhdn-style', self::design_css( self::settings() ) );
    }

    // Shared by frontend and isolated admin preview. Only validated CSS values.
    public static function design_css( $s, $preview = false ) {
        $s = wp_parse_args( $s, self::defaults() );
        $bp = max( 320, min( 1600, absint( $s['breakpoint'] ) ) );
        $width = max( 280, min( 620, absint( $s['drawer_width'] ) ) );
        $duration = max( 0, min( 600, absint( $s['animation_duration'] ) ) );
        $accent = sanitize_hex_color( $s['accent_color'] ) ?: '#303B58';
        $secondary = sanitize_hex_color( $s['secondary_color'] ) ?: '#172133';
        $surface = sanitize_hex_color( $s['surface_color'] ) ?: '#F5F7FA';
        $bg = sanitize_hex_color( $s['background_color'] ) ?: '#FFFFFF';
        $text = sanitize_hex_color( $s['text_color'] ) ?: '#172133';
        $contrast = self::contrast( $accent );
        $header_contrast = self::contrast( $secondary );
        $accent_direction = '#FFFFFF' === $contrast ? '#000000' : '#FFFFFF';
        $header_direction = '#FFFFFF' === $header_contrast ? '#000000' : '#FFFFFF';
        // Preserve saved brand colors. Correct only low-contrast foregrounds
        // in the rendered palette, separately for the background and surface.
        $surface_text = self::readable( $text, $surface );
        $text = self::readable( $text, $bg );
        $readable_accent = self::readable( $accent, $surface );
        $muted = self::mix( $surface, $surface_text, .72 );
        if ( self::contrast_ratio( $muted, $surface ) < 4.5 ) { $muted = $surface_text; }
        // A very different surface color must not make the panel heading
        // illegible on the gradient. Preserve the gradient for normal palettes.
        $panel_start = self::readable_gradient( $text, $surface, $bg ) ? $surface : $bg;
        $eyebrow = self::readable_gradient( $accent, $panel_start, $bg ) ? $accent : $text;
        $border = self::mix( $bg, $text, .14 );
        $css = '.mhdn-root,.mhdn-trigger{' .
            '--mhdn-width:' . $width . 'px;--mhdn-duration:' . $duration . 'ms;--mhdn-accent:' . $accent . ';' .
            '--mhdn-accent-hover:' . self::mix( $accent, $accent_direction, .16 ) . ';--mhdn-accent-readable:' . $readable_accent . ';' .
            '--mhdn-accent-active:' . self::mix( $accent, $accent_direction, .26 ) . ';' .
            '--mhdn-header-contrast:' . $header_contrast . ';' .
            '--mhdn-header-control:' . self::mix( $secondary, $header_direction, .10 ) . ';' .
            '--mhdn-secondary-deep:' . self::mix( $secondary, $header_direction, .15 ) . ';' .
            '--mhdn-primary:' . $accent . ';--mhdn-secondary:' . $secondary . ';--mhdn-text:' . $text . ';' .
            '--mhdn-surface:' . $surface . ';--mhdn-surface-hover:' . self::mix( $surface,$text,.07 ) . ';' .
            '--mhdn-surface-active:' . self::mix( $surface,$text,.13 ) . ';' .
            '--mhdn-bg:' . $bg . ';--mhdn-muted:' . $muted . ';--mhdn-surface-text:' . $surface_text . ';' .
            '--mhdn-panel-start:' . $panel_start . ';--mhdn-eyebrow:' . $eyebrow . ';' .
            '--mhdn-surface-transition:' . ( self::contrast_ratio( $surface_text, $bg ) >= 4.5 && self::contrast_ratio( $text, $surface ) >= 4.5 ? '.17s' : '0s' ) . ';' .
            '--mhdn-border:' . $border . ';--mhdn-border-strong:' . self::mix( $bg,$text,.32 ) . ';' .
            '--mhdn-overlay:rgba(15,23,42,.49);--mhdn-accent-contrast:' . $contrast . ';}';
        $css .= '.mhdn-trigger{--mhdn-trigger-bg:' . $accent . ';--mhdn-trigger-fg:' . $contrast . ';}';
        $css .= '.mhdn-root{direction:' . ( is_rtl() ? 'rtl' : 'ltr' ) . ';}';
        $bounds = array('row_radius'=>array(0,28),'row_height'=>array(44,88),'row_gap'=>array(0,20),'row_padding'=>array(8,24),'font_size'=>array(12,20),'font_weight'=>array(400,900),'header_height'=>array(64,132),'icon_size'=>array(12,24),'thumbnail_size'=>array(32,72));
        $css .= '.mhdn-root{';
        foreach ( $bounds as $key => $range ) {
            $value = max( $range[0], min( $range[1], (int) $s[$key] ) );
            $css .= '--mhdn-' . str_replace('_','-',$key) . ':' . $value . ( 'font_weight' === $key ? '' : 'px' ) . ';';
        }
        $arrow = sanitize_hex_color( $s['arrow_color'] ) ?: $surface_text;
        $css .= '--mhdn-arrow-color:' . self::readable( $arrow, $surface ) . ';--mhdn-arrow-on-bg:' . self::readable( $arrow, $bg ) . ';}';
        if ( ! $preview ) { $css .= self::desktop_css( $bp ); }
        return $css;
    }

    private static function desktop_css( $breakpoint ) {
        // Match the inverse of the runtime query, without a fractional-pixel gap.
        // Only plugin-owned controls: never hide an integrator's .mhdn-open widget.
        return '@media not all and (max-width:' . (int) $breakpoint . 'px){html body .mhdn-root,html body button.mhdn-trigger,html body .mhdn-floating{display:none!important;}}';
    }

    public function critical_css() {
        if ( ! $this->ready() ) { return; }
        $settings = self::settings();
        $width = max( 280, min( 620, absint( $settings['drawer_width'] ) ) );
        $bp = max( 320, min( 1600, absint( $settings['breakpoint'] ) ) );
        echo '<style id="mhdn-first-paint">html body .mhdn-floating[hidden],html body .mhdn-floating[data-mhdn-suppressed]{display:none!important}#mh-universal-mhdn-main-menu.mhdn-root{position:fixed!important;inset:0!important;z-index:2147483000!important;visibility:hidden!important;pointer-events:none!important}#mh-universal-mhdn-main-menu.mhdn-root[data-state="opening"],#mh-universal-mhdn-main-menu.mhdn-root[data-state="open"],#mh-universal-mhdn-main-menu.mhdn-root[data-state="closing"]{visibility:visible!important;pointer-events:auto!important}#mh-universal-mhdn-main-menu .mhdn-drawer{position:absolute!important;top:0!important;bottom:0!important;width:min(92vw,' . (int) $width . 'px)!important}' . self::desktop_css( $bp ) . '</style>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }

    public function render_root() {
        if ( $this->rendered || ! $this->ready() ) { return; }
        echo $this->markup(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        $this->rendered = true;
    }

    public function render_root_fallback() { if ( ! $this->rendered ) { $this->render_root(); } }

    private static function button( $text, $extra = '', $icon_only = false ) {
        $class = 'mhdn-trigger';
        foreach ( preg_split( '/\s+/', trim( (string) $extra ) ) as $part ) {
            if ( $part ) { $class .= ' ' . sanitize_html_class( $part ); }
        }
        if ( $icon_only ) { $class .= ' mhdn-trigger--icon-only'; }
        $svg = '<span class="mhdn-trigger__icon" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false" fill="none"><path d="M4 6.5h16M4 12h16M4 17.5h16" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg></span>';
        return '<button type="button" class="' . esc_attr( $class ) . '" data-mhdn-trigger="main-menu" data-mhdn-label-open="' . esc_attr( MHDN_I18n::get( 'open' ) ) . '" data-mhdn-label-close="' . esc_attr( MHDN_I18n::get( 'close' ) ) . '" aria-label="' . esc_attr( MHDN_I18n::get( 'open' ) ) . '" aria-controls="mh-universal-mhdn-main-menu" aria-haspopup="dialog" aria-expanded="false">' . $svg . ( $icon_only ? '' : '<span class="mhdn-trigger__text">' . esc_html( $text ) . '</span>' ) . '</button>';
    }

    public function shortcode( $attributes = array() ) {
        if ( ! $this->ready() ) { return ''; }
        $attr = shortcode_atts( array( 'text'=>'', 'class'=>'', 'icon_only'=>'0' ), $attributes, 'mh_drillnav' );
        $settings = self::settings();
        $text = '' !== trim( (string) $attr['text'] ) ? $attr['text'] : ( '' !== trim( (string) $settings['trigger_text'] ) ? $settings['trigger_text'] : MHDN_I18n::get( 'menu' ) );
        return self::button( $text, $attr['class'], '1' === (string) $attr['icon_only'] );
    }

    public function floating_trigger() {
        if ( ! $this->ready() ) { return; }
        $s = self::settings();
        if ( 'floating' !== $s['trigger_mode'] ) { return; }
        $position = $s['trigger_position'];
        if ( 'auto' === $position ) { $position = is_rtl() ? 'left' : 'right'; }
        $text = $s['trigger_text'] ?: MHDN_I18n::get( 'menu' );
        // Start hidden; JS reveals this only on pages without an external trigger.
        // An initially usable custom trigger owns the page, even when its header scrolls away.
        // This prevents a brief duplicate-button flash on Elementor headers.
        echo '<div class="mhdn-floating mhdn-floating--' . esc_attr( $position ) . '" data-mhdn-floating="main-menu" hidden>';
        echo self::button( $text, '', empty( $s['trigger_show_text'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo '</div>';
    }

    private static function rgb( $hex ) {
        $hex = ltrim( (string) $hex, '#' );
        if ( strlen( $hex ) === 3 ) { $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2]; }
        return array( hexdec( substr($hex,0,2) ), hexdec(substr($hex,2,2)), hexdec(substr($hex,4,2)) );
    }
    private static function mix( $from, $to, $amount ) {
        $a = self::rgb( $from ); $b = self::rgb( $to );
        return sprintf( '#%02X%02X%02X',
            (int) round( $a[0]*(1-$amount)+$b[0]*$amount ),
            (int) round( $a[1]*(1-$amount)+$b[1]*$amount ),
            (int) round( $a[2]*(1-$amount)+$b[2]*$amount ) );
    }
    private static function luminance( $hex ) {
        $rgb = self::rgb( $hex ); $lum = 0;
        foreach ( array(.2126,.7152,.0722) as $i => $weight ) {
            $value = $rgb[$i] / 255;
            $lum += $weight * ( $value <= .04045 ? $value / 12.92 : pow( ( $value + .055 ) / 1.055, 2.4 ) );
        }
        return $lum;
    }

    public static function contrast_ratio( $first, $second ) {
        $a = self::luminance( $first ); $b = self::luminance( $second );
        return ( max( $a, $b ) + .05 ) / ( min( $a, $b ) + .05 );
    }

    private static function contrast( $hex ) {
        $dark = self::contrast_ratio( $hex, '#172133' );
        $light = self::contrast_ratio( $hex, '#FFFFFF' );
        if ( max( $dark, $light ) >= 4.5 ) { return $dark >= $light ? '#172133' : '#FFFFFF'; }
        // Pure black fills the mid-luminance gap where neither brand dark
        // nor white reaches 4.5:1. One of black/white always meets this target.
        return '#000000';
    }

    private static function readable( $foreground, $background ) {
        return self::contrast_ratio( $foreground, $background ) >= 4.5 ? $foreground : self::contrast( $background );
    }

    private static function readable_gradient( $foreground, $start, $end ) {
        for ( $i = 0; $i <= 10; $i++ ) {
            if ( self::contrast_ratio( $foreground, self::mix( $start, $end, $i / 10 ) ) < 4.5 ) { return false; }
        }
        return true;
    }
}
