<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class MHDN_Admin {
    public function __construct() {
        add_action( 'admin_menu', array( $this,'add_page' ) );
        add_action( 'admin_init', array( $this,'register' ) );
        add_action( 'admin_enqueue_scripts', array( $this,'assets' ) );
        add_action( 'wp_ajax_mhdn_design_preview', array( $this, 'preview' ) );
    }
    private function t( $fa, $en ) {
        return 0 === strpos( (string) get_user_locale(), 'fa' ) ? $fa : $en;
    }
    public function add_page() {
        add_theme_page( 'MH Universal DrillNav', 'MH DrillNav', 'manage_options', 'mh-universal-drillnav', array( $this,'page' ) );
    }
    public function assets( $hook ) {
        if ( 'appearance_page_mh-universal-drillnav' !== $hook ) { return; }
        wp_enqueue_style( 'mhdn-admin', MHDN_URL.'assets/css/admin.css', array(), MHDN_VERSION );
        wp_enqueue_script( 'mhdn-admin', MHDN_URL.'assets/js/admin.js', array(), MHDN_VERSION, true );
        wp_localize_script( 'mhdn-admin', 'MHDNStudio', array(
            'ajax'=>admin_url('admin-ajax.php'), 'nonce'=>wp_create_nonce('mhdn_design_preview'),
            'defaults'=>MHDN_Plugin::defaults(), 'css'=>MHDN_URL.'assets/css/drillnav.css?ver='.MHDN_VERSION,
            'rtl'=>is_rtl(), 'version'=>MHDN_VERSION, 'labels'=>array(
                'loading'=>$this->t('در حال به‌روزرسانی پیش‌نمایش…','Updating preview…'),
                'ready'=>$this->t('پیش‌نمایش تنظیمات فعلی','Preview of current form'),
                'error'=>$this->t('پیش‌نمایش بارگذاری نشد. دوباره تلاش کن.','Preview failed. Try again.'),
                'empty'=>$this->t('منبع انتخابی آیتم قابل نمایش ندارد.','No displayable items in this source.'),
                'dirty'=>$this->t('تغییرات ذخیره نشده','Unsaved changes'),
                'saved'=>$this->t('تنظیمات ذخیره شده','Saved settings'),
                'imported'=>$this->t('تنظیمات وارد شد. منبع فهرست فعلی حفظ شده؛ بررسی و ذخیره کن.','Imported into form. Current menu source retained; review and save.'),
                'invalid'=>$this->t('فایل تنظیمات معتبر نیست.','Invalid settings file.'),
                'reset'=>$this->t('تنظیمات پیش‌فرض روی فرم اعمال شود؟ منبع فعلی حفظ می‌شود.','Apply defaults to the form? Current menu source will be kept.'),
                'copied'=>$this->t('کپی شد','Copied'), 'copyError'=>$this->t('کپی نشد؛ متن را دستی انتخاب کن.','Copy failed; select text manually.'),
                'limited'=>$this->t('نمایش درخت به ۵۰۰ آیتم محدود است.','Tree display is limited to 500 items.'),
                'items'=>$this->t('آیتم قابل نمایش','displayable items'),
                'truncated'=>$this->t('سقف دسته‌بندی اعمال شده است.','Taxonomy limit reached.'),
                'previewTitle'=>$this->t('پیش‌نمایش تعاملی منو','Interactive menu preview'), 'paused'=>$this->t('پیش‌نمایش خودکار خاموش است؛ تازه‌سازی کن.','Auto-preview paused; refresh manually.')
            )
        ) );
    }
    public function register() {
        register_setting( 'mhdn_group', 'mhdn_settings', array( 'type'=>'array', 'sanitize_callback'=>array($this,'sanitize'), 'default'=>MHDN_Plugin::defaults() ) );
    }
    public function sanitize( $input ) {
        $input=is_array($input)?$input:array();
        $d=MHDN_Plugin::defaults(); $out=array();
        foreach ( array('enabled','trigger_show_text','overlay_close','escape_close','reset_on_close','show_category_count','show_category_image','hide_empty_categories','show_footer_account','show_footer_cart','observe_triggers','overlay_blur','show_root_heading','show_panel_count') as $key ) {
            $out[$key]=isset($input[$key]) && in_array($input[$key],array(1,'1',true),true) ? 1 : 0;
        }
        if ( empty($input['_studio']) ) { foreach (array('show_root_heading','show_panel_count') as $key) { if (!array_key_exists($key,$input)) { $out[$key]=$d[$key]; } } }
        $sources=MHDN_Source::options();
        $source = isset( $input['source'] ) && is_scalar( $input['source'] ) ? (string) $input['source'] : 'auto';
        $out['source'] = isset( $sources[ $source ] ) ? $source : 'auto';
        foreach ( array('drawer_side'=>array('auto','right','left'),'trigger_mode'=>array('floating','manual'),'trigger_position'=>array('auto','right','left'),'render_mode'=>array('auto','eager','lazy'),'observer_scope'=>array('document','header'),'design_preset'=>array('card','minimal','compact','catalog'),'header_mark'=>array('icon','site_logo','none')) as $key=>$values ) {
            $out[$key]=isset($input[$key])&&in_array($input[$key],$values,true)?$input[$key]:$d[$key];
        }
        foreach ( array('nav_title'=>100,'trigger_text'=>80) as $key=>$limit ) {
            $value=sanitize_text_field( isset($input[$key]) && is_scalar($input[$key]) ? (string)$input[$key] : '' );
            if ( function_exists('mb_substr') ) { $out[$key]=mb_substr($value,0,$limit); }
            else { preg_match('/^.{0,' . $limit . '}/us', $value, $match); $out[$key]=$match[0]??''; }
        }
        foreach ( array('breakpoint'=>array(320,1600),'drawer_width'=>array(280,620),'animation_duration'=>array(0,600),'row_radius'=>array(0,28),'row_height'=>array(44,88),'row_gap'=>array(0,20),'row_padding'=>array(8,24),'font_size'=>array(12,20),'font_weight'=>array(400,900),'header_height'=>array(64,132),'icon_size'=>array(12,24),'thumbnail_size'=>array(32,72)) as $key=>$bounds ) {
            $value = isset($input[$key]) && is_scalar($input[$key]) ? $input[$key] : $d[$key];
            $out[$key]=max($bounds[0],min($bounds[1],(int)$value));
        }
        foreach ( array('accent_color','secondary_color','surface_color','background_color','text_color') as $key ) {
            $value = isset($input[$key]) && is_scalar($input[$key]) ? (string)$input[$key] : '';
            $hex=sanitize_hex_color($value)?:$d[$key];
            if ( strlen($hex)===4 ) { $hex='#'.$hex[1].$hex[1].$hex[2].$hex[2].$hex[3].$hex[3]; }
            $out[$key]=$hex;
        }
        $out['arrow_color'] = isset($input['arrow_color']) && is_string($input['arrow_color']) ? (sanitize_hex_color($input['arrow_color']) ?: '') : '';
        if ( strlen($out['arrow_color']) === 4 ) { $h=$out['arrow_color']; $out['arrow_color']='#'.$h[1].$h[1].$h[2].$h[2].$h[3].$h[3]; }
        $limit = isset($input['taxonomy_limit']) && is_scalar($input['taxonomy_limit']) ? $input['taxonomy_limit'] : $d['taxonomy_limit'];
        $out['taxonomy_limit'] = max( 100, min( 2500, (int) $limit ) );
        return $out;
    }
    private function check( $s, $key, $label ) {
        echo '<label class="mhdn-setting mhdn-setting--check"><input type="checkbox" name="mhdn_settings['.esc_attr($key).']" value="1" '.checked(!empty($s[$key]),true,false).'><span>'.esc_html($label).'</span></label>';
    }
    private function select( $s, $key, $label, $options ) {
        echo '<label class="mhdn-setting"><span>'.esc_html($label).'</span><select name="mhdn_settings['.esc_attr($key).']">';
        foreach ($options as $value=>$name) { echo '<option value="'.esc_attr($value).'" '.selected($value,$s[$key],false).'>'.esc_html($name).'</option>'; }
        echo '</select></label>';
    }
    private function input( $s, $key, $label, $type='text', $min='', $max='' ) {
        echo '<label class="mhdn-setting"><span>'.esc_html($label).'</span><input name="mhdn_settings['.esc_attr($key).']" type="'.esc_attr($type).'" value="'.esc_attr($s[$key]).'"';
        if ($type==='number') { echo ' min="'.esc_attr($min).'" max="'.esc_attr($max).'" step="1" required'; }
        echo '></label>';
    }
    public function preview() {
        if ( ! current_user_can('manage_options') ) { wp_send_json_error(array('message'=>'Forbidden'),403); }
        check_ajax_referer('mhdn_design_preview','nonce');
        $raw = isset($_POST['settings']) && is_string($_POST['settings']) ? wp_unslash($_POST['settings']) : '';
        if ( strlen($raw) > 24000 ) { wp_send_json_error(array('message'=>'Payload too large'),413); }
        $input = json_decode($raw,true,16);
        if ( ! is_array($input) || json_last_error() !== JSON_ERROR_NONE ) { wp_send_json_error(array('message'=>'Invalid settings'),400); }
        $s = $this->sanitize($input);
        $html = (new MHDN_Renderer($s))->render();
        wp_send_json_success(array('html'=>$html,'css'=>MHDN_Plugin::design_css($s,true),'truncated'=>MHDN_Source::was_truncated()));
    }
    private function heading($fa,$en,$desc_fa='',$desc_en='') {
        echo '<div class="mhdn-section-heading"><h2>'.esc_html($this->t($fa,$en)).'</h2>';
        if ($desc_en) { echo '<p>'.esc_html($this->t($desc_fa,$desc_en)).'</p>'; }
        echo '</div>';
    }
    private function color($s,$key,$fa,$en) {
        $value=sanitize_hex_color($s[$key]) ?: '';
        if ( strlen($value) === 4 ) { $value='#'.$value[1].$value[1].$value[2].$value[2].$value[3].$value[3]; }
        echo '<div class="mhdn-color"><label for="mhdn-'.esc_attr($key).'">'.esc_html($this->t($fa,$en)).'</label><div class="mhdn-color__control"><input type="color" data-color="'.esc_attr($key).'" aria-label="'.esc_attr($this->t($fa,$en)).'" value="'.esc_attr($value?:'#172133').'"><input id="mhdn-'.esc_attr($key).'" class="mhdn-hex" type="text" name="mhdn_settings['.esc_attr($key).']" value="'.esc_attr($value).'" placeholder="Auto" maxlength="7" pattern="#[0-9a-fA-F]{3}([0-9a-fA-F]{3})?" dir="ltr"></div></div>';
    }
    private function snippet($label,$value) {
        echo '<div class="mhdn-snippet"><h3>'.esc_html($label).'</h3><div><code dir="ltr">'.esc_html($value).'</code><button type="button" class="button" data-copy="'.esc_attr($value).'">'.esc_html($this->t('کپی','Copy')).'</button></div></div>';
    }
    public function page() {
        if (!current_user_can('manage_options')) {return;}
        $s=MHDN_Plugin::settings();
        $source=MHDN_Source::resolve($s['source']);
        $count=count(MHDN_Source::items($s));
        $truncated=MHDN_Source::was_truncated();
        $tabs=array('setup'=>$this->t('راه‌اندازی','Setup'),'design'=>$this->t('ظاهر و طراحی','Design'),'behavior'=>$this->t('رفتار و ابعاد','Behavior'),'content'=>$this->t('محتوا و دسته‌بندی','Content'),'performance'=>$this->t('عملکرد','Performance'),'integration'=>$this->t('اتصال به هدر','Integration'),'tools'=>$this->t('ابزارها','Tools'));
        ?>
        <div class="wrap mhdn-admin" id="mhdn-studio">
            <header class="mhdn-hero"><div><div class="mhdn-kicker">MH / NAVIGATION STUDIO</div><h1>MH Universal DrillNav <span><?php echo esc_html(MHDN_VERSION); ?></span></h1><p><?php echo esc_html($this->t('طراحی و مدیریت منوی موبایل، بدون تغییر فهرست اصلی سایت.','Design and manage mobile navigation without modifying original menus.')); ?></p></div><div class="mhdn-hero__actions"><span id="mhdn-save-state" aria-live="polite"><?php echo esc_html($this->t('تنظیمات ذخیره شده','Saved settings')); ?></span><button type="submit" form="mhdn-settings-form" class="button button-primary mhdn-save"><?php echo esc_html($this->t('ذخیره تنظیمات','Save settings')); ?></button></div></header>
            <?php settings_errors('mhdn_settings'); ?>
            <?php if ($truncated || !$count): ?><div class="notice notice-warning inline"><p><?php echo esc_html($truncated?$this->t('سقف دسته‌بندی اعمال شده؛ منبع را بررسی کن.','Taxonomy limit reached; review the source.'):$this->t('منبع ذخیره‌شده آیتمی ندارد. منبع منو را انتخاب کن.','Saved source has no items. Select a navigation source.')); ?></p></div><?php endif; ?>
            <div class="mhdn-metrics"><div><span><?php echo esc_html($this->t('منبع ذخیره‌شده','Saved source')); ?></span><strong dir="ltr"><?php echo esc_html($source?:'—'); ?></strong></div><div><span><?php echo esc_html($this->t('آیتم خام','Raw items')); ?></span><strong><?php echo esc_html(number_format_i18n($count)); ?></strong></div><div><span><?php echo esc_html($this->t('Object Cache خارجی','External object cache')); ?></span><strong><?php echo esc_html(wp_using_ext_object_cache()?$this->t('فعال','Available'):$this->t('غیرفعال','Unavailable')); ?></strong></div><div><span><?php echo esc_html($this->t('وضعیت افزونه','Plugin status')); ?></span><strong><?php echo esc_html(!empty($s['enabled'])?$this->t('فعال','Enabled'):$this->t('غیرفعال','Disabled')); ?></strong></div></div>
            <nav class="mhdn-tabs" aria-label="<?php echo esc_attr($this->t('تنظیمات منو','Navigation settings')); ?>">
                <?php foreach($tabs as $key=>$label): ?><button type="button" data-tab="<?php echo esc_attr($key); ?>" aria-controls="mhdn-tab-<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></button><?php endforeach; ?>
            </nav>
            <div class="mhdn-workspace">
                <form action="options.php" method="post" id="mhdn-settings-form">
                    <?php settings_fields('mhdn_group'); ?><input type="hidden" name="mhdn_settings[_studio]" value="1">
                    <section class="mhdn-section" id="mhdn-tab-setup" data-panel="setup">
                        <?php $this->heading('راه‌اندازی منو','Navigation setup','منبع و روش اتصال را انتخاب کن.','Choose the source and trigger placement.'); ?>
                        <?php $this->check($s,'enabled',$this->t('فعال‌سازی منوی موبایل','Enable mobile navigation')); $this->select($s,'source',$this->t('منبع آیتم‌ها','Navigation source'),MHDN_Source::options()); ?>
                        <?php $this->select($s,'trigger_mode',$this->t('نحوه نمایش دکمه','Trigger placement'),array('floating'=>$this->t('شناور جایگزین هوشمند','Smart floating fallback'),'manual'=>$this->t('دستی: آیکن المنتور / کلاس CSS / شورت‌کد','Manual: Elementor icon / CSS class / shortcode'))); ?>
                        <p class="mhdn-note"><?php echo esc_html($this->t('برای آیکن Elementor با کلاس mhdn-open، حالت دستی مناسب است. در این حالت هیچ دکمه شناوری ساخته نمی‌شود.','For an Elementor icon with mhdn-open, use Manual. No floating trigger is rendered.')); ?></p>
                        <div class="mhdn-grid2" data-floating-fields><?php $this->select($s,'trigger_position',$this->t('سمت شناور','Floating side'),array('auto'=>$this->t('خودکار','Auto'),'left'=>$this->t('چپ','Left'),'right'=>$this->t('راست','Right'))); $this->check($s,'trigger_show_text',$this->t('نمایش متن کنار آیکن تولیدشده','Show generated trigger text')); ?></div>
                        <?php $this->input($s,'trigger_text',$this->t('متن دکمه تولیدشده (اختیاری)','Generated trigger label (optional)')); ?>
                    </section>
                    <section class="mhdn-section" id="mhdn-tab-design" data-panel="design">
                        <?php $this->heading('هویت بصری','Design system','استایل آماده انتخاب کن، سپس جزئیات را تغییر بده. رنگ‌های برند با تغییر استایل حفظ می‌شوند.','Choose a preset, then fine-tune. Presets preserve brand colors.'); ?>
                        <fieldset class="mhdn-presets"><legend><?php echo esc_html($this->t('استایل منو','Menu preset')); ?></legend>
                        <?php foreach(array('card'=>array('Card','کارت‌محور'),'minimal'=>array('Minimal','مینیمال'),'compact'=>array('Compact','فشرده'),'catalog'=>array('Catalog','کاتالوگ')) as $key=>$label): ?>
                        <label class="mhdn-preset"><input type="radio" name="mhdn_settings[design_preset]" value="<?php echo esc_attr($key); ?>" <?php checked($s['design_preset'],$key); ?>><span class="mhdn-preset__visual" data-style="<?php echo esc_attr($key); ?>"><i></i><i></i><i></i></span><strong><?php echo esc_html($label[0]); ?></strong><small><?php echo esc_html($this->t($label[1],$label[0])); ?></small></label>
                        <?php endforeach; ?></fieldset>
                        <h3><?php echo esc_html($this->t('پالت رنگ','Color palette')); ?></h3><div class="mhdn-color-grid">
                        <?php foreach(array('accent_color'=>array('رنگ اصلی','Accent'),'secondary_color'=>array('سربرگ','Header'),'text_color'=>array('متن','Text'),'surface_color'=>array('سطح کارت‌ها','Surface'),'background_color'=>array('پس‌زمینه','Background'),'arrow_color'=>array('فلش‌ها (خالی = خودکار)','Arrows (blank = auto)')) as $key=>$label) $this->color($s,$key,$label[0],$label[1]); ?>
                        </div><p class="mhdn-note" id="mhdn-contrast" aria-live="polite"></p>
                        <h3><?php echo esc_html($this->t('ابعاد و تایپوگرافی','Spacing and typography')); ?></h3><div class="mhdn-grid3">
                        <?php foreach(array('row_radius'=>array('گردی ردیف','Row radius',0,28),'row_height'=>array('حداقل ارتفاع ردیف','Min row height',44,88),'row_gap'=>array('فاصله ردیف‌ها','Row gap',0,20),'row_padding'=>array('پدینگ افقی ردیف','Row padding',8,24),'font_size'=>array('اندازه فونت آیتم','Item font size',12,20),'font_weight'=>array('وزن فونت آیتم','Item font weight',400,900),'header_height'=>array('حداقل ارتفاع سربرگ','Min header height',64,132),'icon_size'=>array('اندازه فلش','Arrow size',12,24),'thumbnail_size'=>array('اندازه تصویر','Thumbnail size',32,72)) as $key=>$row) $this->input($s,$key,$this->t($row[0],$row[1]).('font_weight'===$key?'':' (px)'),'number',$row[2],$row[3]); ?>
                        </div><h3><?php echo esc_html($this->t('سربرگ و عنوان‌ها','Header and headings')); ?></h3>
                        <?php $this->input($s,'nav_title',$this->t('عنوان منو (خالی = نام سایت)','Drawer title (blank = site name)')); $this->select($s,'header_mark',$this->t('نماد سربرگ','Header mark'),array('icon'=>$this->t('آیکن پیش‌فرض','Default icon'),'site_logo'=>$this->t('لوگوی تنظیم‌شده قالب (در غیر این صورت آیکن)','Theme custom logo (fallback to icon)'),'none'=>$this->t('بدون نماد','None'))); $this->check($s,'show_root_heading',$this->t('نمایش عنوان تکراری سطح اول','Show root-level heading')); $this->check($s,'show_panel_count',$this->t('نمایش تعداد آیتم هر سطح','Show panel item count')); ?>
                        <p class="mhdn-note"><?php echo esc_html($this->t('فونت از قالب سایت به ارث می‌رسد؛ پیش‌نمایش از فونت مدیریت استفاده می‌کند.','Typography inherits the site font; preview uses the admin font.')); ?></p>
                    </section>
                    <section class="mhdn-section" id="mhdn-tab-behavior" data-panel="behavior">
                        <?php $this->heading('رفتار و ابعاد پنل','Drawer behavior','Breakpoint را با هدر المنتور هماهنگ کن.','Match the breakpoint to your site header.'); ?>
                        <div class="mhdn-grid3"><?php $this->input($s,'breakpoint','Breakpoint (px)','number',320,1600); $this->input($s,'drawer_width',$this->t('عرض پنل (px)','Drawer width (px)'),'number',280,620); $this->input($s,'animation_duration',$this->t('انیمیشن (ms)','Animation (ms)'),'number',0,600); ?></div>
                        <?php $this->select($s,'drawer_side',$this->t('سمت باز شدن پنل','Drawer side'),array('auto'=>'Auto RTL / LTR','left'=>$this->t('چپ','Left'),'right'=>$this->t('راست','Right'))); $this->check($s,'overlay_close',$this->t('بستن با کلیک پس‌زمینه','Overlay closes menu')); $this->check($s,'escape_close',$this->t('بستن با Escape','Escape closes menu')); $this->check($s,'reset_on_close',$this->t('شروع از سطح اول پس از بستن','Reset to first level after close')); ?>
                    </section>
                    <section class="mhdn-section" id="mhdn-tab-content" data-panel="content">
                        <?php $this->heading('محتوا و دسته‌بندی','Menu content','نمایش تصاویر، شمارنده و میانبرها اختیاری است.','Category media, counts and shortcuts are optional.'); $this->check($s,'hide_empty_categories',$this->t('عدم نمایش دسته‌بندی‌های خالی','Hide empty categories')); $this->check($s,'show_category_count',$this->t('نمایش تعداد محصولات دسته‌بندی','Show category counts')); $this->check($s,'show_category_image',$this->t('نمایش تصویر دسته‌های ووکامرس','Show WooCommerce category thumbnails')); $this->input($s,'taxonomy_limit',$this->t('حداکثر تعداد آیتم منبع دسته‌بندی','Maximum taxonomy items'),'number',100,2500); ?>
                        <p class="mhdn-note"><?php echo esc_html($this->t('Catalog تصاویر واقعی دسته‌ها را بزرگ‌تر نمایش می‌دهد؛ تصاویر باید در ووکامرس تنظیم شده باشند.','Catalog emphasizes real WooCommerce thumbnails when enabled and available.')); ?></p>
                        <h3><?php echo esc_html($this->t('میانبرهای پایین منو','Footer shortcuts')); ?></h3><?php $this->check($s,'show_footer_account',$this->t('حساب کاربری','Account')); $this->check($s,'show_footer_cart',$this->t('سبد خرید ووکامرس','WooCommerce cart')); ?>
                        <p class="mhdn-note"><?php echo esc_html($this->t('شمارنده سبد خرید وابسته به رندر سرور است و با AJAX یا کش صفحه لزوماً به‌روز نمی‌شود.','Cart count is server-rendered and may be stale with AJAX or page caching.')); ?></p>
                    </section>
                    <section class="mhdn-section" id="mhdn-tab-performance" data-panel="performance">
                        <?php $this->heading('عملکرد و سازگاری','Performance','موتور نسخه ۱.۳، با حالت کم‌مصرف دسکتاپ حفظ شده است.','The 1.3 engine and dormant desktop runtime are retained.'); ?>
                        <?php $this->select($s,'render_mode',$this->t('روش رندر زیرمنوها','Panel rendering'),array('auto'=>$this->t('خودکار (پیشنهادی)','Auto (recommended)'),'eager'=>$this->t('رندر کامل','Full render'),'lazy'=>$this->t('فعال‌سازی در اولین ورود','Mount on first visit'))); $this->check($s,'observe_triggers',$this->t('شناسایی دکمه‌های پویای هدر','Discover dynamic header controls')); $this->select($s,'observer_scope',$this->t('محدوده پایش','Observer scope'),array('document'=>$this->t('کل صفحه (سازگاری بیشتر)','Document (compatibility)'),'header'=>$this->t('هدر و دکمه‌های شناخته‌شده (سبک‌تر)','Header and known controls (lighter)'))); $this->check($s,'overlay_blur',$this->t('تار کردن پس‌زمینه','Blur background')); ?>
                        <p class="mhdn-note"><?php echo esc_html($this->t('در حالت هدر، کانتینرهای خارج از هدر را با mhdn-observe-scope مشخص کن. فایل drillnav.js را از Delay Until Interaction خارج کن.','In Header mode, mark extra wrappers with mhdn-observe-scope. Exclude drillnav.js from Delay Until Interaction.')); ?></p>
                        <?php $this->snippet('Runtime diagnostics','window.MHDrillNav.inspect()'); ?>
                    </section>
                    <section class="mhdn-section" id="mhdn-tab-integration" data-panel="integration">
                        <?php $this->heading('اتصال به Elementor','Header integration','روی المان Icon در Advanced → CSS Classes کلاس زیر را بدون نقطه بگذار.','On your Elementor Icon, add this class in Advanced → CSS Classes, without a dot.'); $this->snippet('CSS class','mhdn-open'); $this->snippet($this->t('محدوده اختیاری پایش هدر','Optional observer scope'),'mhdn-observe-scope'); $this->snippet('Shortcode','[mh_drillnav]'); $this->snippet('Icon-only shortcode','[mh_drillnav icon_only="1"]'); $this->snippet('JavaScript API','window.MHDrillNav.open()'); ?>
                        <p class="mhdn-note"><?php echo esc_html($this->t('برای آیکن اختصاصی لینک خاصی لازم نیست. نمایش در دسکتاپ را با Responsive المنتور مدیریت کن.','No special URL is required. Use Elementor responsive visibility for the custom icon.')); ?></p>
                    </section>
                    <section class="mhdn-section" id="mhdn-tab-tools" data-panel="tools">
                        <?php $this->heading('انتقال تنظیمات','Settings tools','فقط تنظیمات فرم منتقل می‌شوند؛ فهرست‌ها و محصولات تغییر نمی‌کنند.','Only form settings are transferred; menus and products are never edited.'); ?>
                        <div class="mhdn-tool"><h3><?php echo esc_html($this->t('خروجی JSON','Export JSON')); ?></h3><p><?php echo esc_html($this->t('نسخه‌ای از تنظیمات فعلی فرم، شامل تغییرات ذخیره‌نشده.','Exports the current form, including unsaved edits.')); ?></p><button type="button" class="button" id="mhdn-export"><?php echo esc_html($this->t('دریافت خروجی','Export settings')); ?></button></div>
                        <div class="mhdn-tool"><h3><?php echo esc_html($this->t('ورود تنظیمات','Import settings')); ?></h3><p><?php echo esc_html($this->t('شناسه منو بین سایت‌ها قابل انتقال نیست؛ منبع فعلی حفظ می‌شود. پس از بررسی، ذخیره کن.','Menu IDs are site-specific; current source is retained. Review before saving.')); ?></p><input type="file" id="mhdn-import" accept=".json,application/json" aria-label="Import JSON"></div>
                        <div class="mhdn-tool"><h3><?php echo esc_html($this->t('بازگردانی پیش‌فرض','Reset defaults')); ?></h3><p><?php echo esc_html($this->t('تنظیمات فقط در فرم بازنشانی می‌شوند؛ منبع حفظ می‌شود.','Stages defaults in the form; current source is retained.')); ?></p><button type="button" class="button" id="mhdn-reset"><?php echo esc_html($this->t('بازنشانی فرم','Reset form')); ?></button></div>
                        <p id="mhdn-tool-status" role="status"></p>
                    </section>
                    <div class="mhdn-form-footer"><button class="button button-primary" type="submit"><?php echo esc_html($this->t('ذخیره تنظیمات','Save settings')); ?></button><span><?php echo esc_html($this->t('تغییرات پس از ذخیره در سایت اعمال می‌شوند.','Changes apply to the site after saving.')); ?></span></div>
                </form>
                <aside class="mhdn-preview-card" aria-label="<?php echo esc_attr($this->t('پیش‌نمایش','Preview')); ?>">
                    <div class="mhdn-preview-head"><div><h2><?php echo esc_html($this->t('پیش‌نمایش زنده','Live preview')); ?></h2><p id="mhdn-preview-status" role="status"><?php echo esc_html($this->t('در انتظار بارگذاری…','Waiting for preview…')); ?></p></div><button type="button" class="button" id="mhdn-refresh"><?php echo esc_html($this->t('تازه‌سازی','Refresh')); ?></button></div>
                    <div class="mhdn-preview-switch"><button type="button" id="mhdn-phone-view" aria-pressed="true"><?php echo esc_html($this->t('موبایل','Mobile')); ?></button><button type="button" id="mhdn-tree-view" aria-pressed="false"><?php echo esc_html($this->t('درخت منو','Menu tree')); ?></button></div>
                    <div class="mhdn-phone"><iframe id="mhdn-preview" title="<?php echo esc_attr($this->t('پیش‌نمایش منو','Navigation preview')); ?>" sandbox="allow-same-origin" referrerpolicy="no-referrer"></iframe></div><div id="mhdn-tree" hidden></div>
                    <label class="mhdn-live-switch"><input type="checkbox" id="mhdn-auto-preview" checked> <?php echo esc_html($this->t('به‌روزرسانی خودکار پیش‌نمایش','Auto-refresh preview')); ?></label><p class="mhdn-preview-note"><?php echo esc_html($this->t('رندر واقعی منبع انتخابی در محیط مدیریت؛ لینک‌ها غیرفعال‌اند. پیش‌نمایش طراحی با فونت مدیریت است و جایگزین تست هدر، انیمیشن و کش در سایت نیست.','Actual selected source in admin context; links are disabled. Design preview uses admin typography and does not replace live header, animation or cache testing.')); ?></p>
                </aside>
            </div>
        </div>
        <?php
    }
}
