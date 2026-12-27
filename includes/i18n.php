<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
final class MHDN_I18n {
    private static $words = array(
        'menu' => array( 'en'=>'Menu','fa'=>'منو','ar'=>'القائمة' ),
        'navigation'=>array( 'en'=>'Navigation','fa'=>'فهرست','ar'=>'التنقل' ),
        'back'=>array( 'en'=>'Back','fa'=>'بازگشت','ar'=>'رجوع' ),
        'open'=>array( 'en'=>'Open menu','fa'=>'باز کردن منو','ar'=>'فتح القائمة' ),
        'close'=>array( 'en'=>'Close menu','fa'=>'بستن منو','ar'=>'إغلاق القائمة' ),
        'view_all'=>array( 'en'=>'View all','fa'=>'مشاهده همه','ar'=>'عرض الكل' ),
        'options'=>array( 'en'=>'options','fa'=>'گزینه','ar'=>'خيارات' ),
        'account'=>array( 'en'=>'My account','fa'=>'حساب کاربری','ar'=>'حسابي' ),
        'cart'=>array( 'en'=>'Cart','fa'=>'سبد خرید','ar'=>'السلة' ),
    );
    public static function get( $key ) {
        $lang = substr( strtolower( (string) determine_locale() ), 0, 2 );
        if ( ! in_array( $lang, array( 'fa', 'ar' ), true ) ) { $lang = 'en'; }
        return self::$words[ $key ][ $lang ] ?? $key;
    }
}
