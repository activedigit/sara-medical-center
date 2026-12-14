<?php
/**
 * Current language and the theme's string dictionary.
 *
 * Every string the theme prints itself comes from this file, keyed by language (ar, he, en), not from gettext.
 * The chrome strings are copied from the site (src/i18n/locales/*.json, src/config/site.ts and the components, as
 * listed in the chrome spec), so store labels always equal the site labels. WooCommerce's own strings still come
 * from its language packs.
 *
 * @package SaraShop
 */

defined( 'ABSPATH' ) || exit;

/**
 * Language slugs, in switcher order.
 *
 * @return string[]
 */
function sara_languages(): array {
	return array( 'ar', 'he', 'en' );
}

/**
 * Current store language: Polylang's current language when it is one of ours, else Arabic (the default).
 */
function sara_lang(): string {
	$lang = function_exists( 'pll_current_language' ) ? pll_current_language( 'slug' ) : '';
	return is_string( $lang ) && in_array( $lang, sara_languages(), true ) ? $lang : 'ar';
}

/**
 * Document attributes of a language: html lang, dir and the native name shown in the switcher.
 *
 * @param string $lang Language slug.
 * @return array{htmlLang: string, dir: string, name: string}
 */
function sara_lang_meta( string $lang ): array {
	$meta = array(
		'ar' => array(
			'htmlLang' => 'ar-IL',
			'dir'      => 'rtl',
			'name'     => 'العربية',
		),
		'he' => array(
			'htmlLang' => 'he-IL',
			'dir'      => 'rtl',
			'name'     => 'עברית',
		),
		'en' => array(
			'htmlLang' => 'en-US',
			'dir'      => 'ltr',
			'name'     => 'English',
		),
	);
	return $meta[ $lang ] ?? $meta['ar'];
}

/**
 * The dictionary.
 *
 * @return array<string, array<string, string>>
 */
function sara_strings(): array {
	static $strings = null;
	if ( null !== $strings ) {
		return $strings;
	}

	$strings = array(
		'ar' => array(
			// Site chrome (identical to the site).
			'skipLink'               => 'انتقل إلى المحتوى',
			'siteName'               => 'مركز سارة الطبي',
			'siteShortName'          => 'مركز سارة',
			'tagline'                => 'أكبر مركز طوارئ وخدمات صحية ليلية في أم الفحم والمنطقة',
			'footerAbout'            => 'نسعى لتقديم خدمات طبية متميزة بمعايير مهنية وإنسانية عالية، تشمل الطوارئ والرعاية المتخصصة لجميع أبناء المجتمع العربي في أم الفحم والمنطقة.',
			'nav.home'               => 'الرئيسية',
			'nav.about'              => 'عن المركز',
			'nav.services'           => 'خدماتنا',
			'nav.doctors'            => 'الطاقم الطبي',
			'nav.news'               => 'الأخبار',
			'nav.insurance'          => 'صناديق المرضى',
			'nav.shop'               => 'المتجر',
			'nav.contact'            => 'اتصل بنا',
			'nav.booking'            => 'حجز دور',
			'navAriaLabel'           => 'القائمة',
			'menuButtonLabel'        => 'القائمة',
			'drawerTitle'            => 'القائمة',
			'closeLabel'             => 'إغلاق',
			'languageLabel'          => 'اللغة',
			'quickContactGroupLabel' => 'تواصل سريع',
			'callNow'                => 'اتصل الآن',
			'callAria'               => 'اتصل الآن 04-884-8080',
			'bookNow'                => 'احجز دور',
			'whatsapp'               => 'واتساب',
			'whatsappPrefill'        => 'مرحباً، أرغب في الاستفسار',
			'wazeFloatingLabel'      => 'الوصول عبر Waze',
			'wazeBarLabel'           => 'ويز',
			'footer.quickLinks'      => 'روابط سريعة',
			'footer.contactInfo'     => 'معلومات التواصل',
			'footer.followUs'        => 'تابعنا',
			'footer.hours'           => 'ساعات العمل',
			'footer.rights'          => 'جميع الحقوق محفوظة',
			'footer.privacyPolicy'   => 'سياسة الخصوصية',
			'footer.accessibility'   => 'بيان النفاذية',
			'footer.publicFeedback'  => 'آراؤكم واقتراحاتكم',
			'hours.sundayThursday'   => 'الأحد - الخميس',
			'hours.friday'           => 'الجمعة',
			'hours.saturday'         => 'السبت',
			'hours.emergencyNote'    => 'خدمة طوارئ',
			'address'                => 'بناية بوابة المدينة، الطابق الثاني، شارع القدس، أم الفحم',

			// Store.
			'storeTitle'             => 'متجر مركز سارة الطبي',
			'storeEyebrow'           => 'منتجات أورثوبيدية',
			'shopSubtitle'           => 'دعامات ونعال داخلية وجوارب ضاغطة ومساعدات المشي، لمزيد من الراحة والثبات في حياتك اليومية.',
			'allProducts'            => 'جميع المنتجات',
			'browseAll'              => 'تصفّح جميع المنتجات',
			'shopByCategory'         => 'تسوّق حسب الفئة',
			'categoriesNav'          => 'فئات المنتجات',
			'viewProducts'           => 'عرض المنتجات',
			'featured'               => 'منتجات مختارة',
			'latest'                 => 'أحدث المنتجات',
			'sale'                   => 'تخفيض',
			'outOfStock'             => 'غير متوفر حالياً',
			'cart'                   => 'سلة التسوق',
			'storePolicies'          => 'سياسات المتجر',
			'myAccount'              => 'حسابي',
			'info.title'             => 'قبل أن تطلب',
			'info.pickup.title'      => 'استلام من المركز',
			'info.pickup.text'       => 'اطلب عبر الموقع واستلم طلبك من مركزنا في أم الفحم.',
			'info.pay.title'         => 'الدفع عند الاستلام',
			'info.pay.text'          => 'تدفع عند استلام طلبك: في المركز، أو للمندوب عند التوصيل إلى منزلك.',
			'info.vat.title'         => 'الأسعار تشمل ضريبة القيمة المضافة',
			'info.vat.text'          => 'السعر المعروض هو السعر النهائي، وتظهر رسوم التوصيل، إن وُجدت، قبل إتمام الطلب.',
			'info.consult.title'     => 'استشر طبيبك',
			'info.consult.text'      => 'ننصحك باستشارة طبيب أو أخصائي علاج طبيعي قبل اختيار المنتج واستخدامه.',
			// From shop/seed/content/strings.json.
			'consultNote'            => 'لستَ متأكداً من المنتج المناسب لك؟ ننصحك باستشارة طبيب أو أخصائي علاج طبيعي قبل الاستخدام. المعلومات في المتجر لا تغني عن الاستشارة الطبية.',
			'vatNote'                => 'الأسعار نهائية وتشمل ضريبة القيمة المضافة. تظهر رسوم التوصيل، إن وُجدت، قبل إتمام الطلب.',
			'pickupBadge'            => 'استلام من مركزنا في أم الفحم',
			// WooCommerce strings that its language packs leave in English.
			'productDetails'         => 'تفاصيل المنتج',
			// WooCommerce labels in the store's words: the shipping row of the totals and the pagination arrows.
			'shippingRow'            => 'الاستلام أو التوصيل',
			'prevPage'               => 'الصفحة السابقة',
			'nextPage'               => 'الصفحة التالية',
			// Description of store pages that have none of their own (meta description and social cards).
			'metaDescription'        => 'دعامات ونعال داخلية وجوارب ضاغطة ومساعدات المشي من مركز سارة الطبي، مع استلام من المركز في أم الفحم أو توصيل إلى المنزل.',
			// Other pages.
			'notFoundTitle'          => 'الصفحة غير موجودة',
			'notFoundText'           => 'ربما نُقلت الصفحة أو حُذفت. يمكنك العودة إلى المتجر أو البحث عن منتج.',
			'backToStore'            => 'العودة إلى المتجر',
			'visitSite'              => 'زيارة موقع المركز',
			'searchLabel'            => 'البحث عن منتج',
			'searchPlaceholder'      => 'ابحث عن منتج',
			'searchButton'           => 'بحث',
			'searchResults'          => 'نتائج البحث عن: %s',
			'noResults'              => 'لم نجد نتائج مطابقة. جرّب كلمة بحث أخرى.',
			'breadcrumb'             => 'مسار التنقل',
			'emptyCartTitle'         => 'سلة التسوق فارغة',
			'emptyCartText'          => 'لم تُضف أي منتج بعد. تصفّح المتجر واختر ما يناسبك.',
		),

		'he' => array(
			// Site chrome (identical to the site).
			'skipLink'               => 'דלגו לתוכן',
			'siteName'               => 'מרכז שארה לרפואה דחופה',
			'siteShortName'          => 'מרכז שארה',
			'tagline'                => 'מרכז הרפואה הדחופה הגדול באום אל-פחם והסביבה',
			'footerAbout'            => 'אנו שואפים לספק שירותים רפואיים מצוינים בסטנדרטים מקצועיים וערכיים גבוהים, הכוללים חירום וטיפול מומחה לכל בני החברה הערבית באום אל-פחם והאזור.',
			'nav.home'               => 'ראשי',
			'nav.about'              => 'אודות',
			'nav.services'           => 'השירותים שלנו',
			'nav.doctors'            => 'הצוות הרפואי',
			'nav.news'               => 'חדשות',
			'nav.insurance'          => 'קופות חולים',
			'nav.shop'               => 'חנות',
			'nav.contact'            => 'צור קשר',
			'nav.booking'            => 'קביעת תור',
			'navAriaLabel'           => 'תפריט',
			'menuButtonLabel'        => 'תפריט',
			'drawerTitle'            => 'תפריט',
			'closeLabel'             => 'סגירה',
			'languageLabel'          => 'שפה',
			'quickContactGroupLabel' => 'יצירת קשר מהירה',
			'callNow'                => 'התקשרו עכשיו',
			'callAria'               => 'התקשרו עכשיו 04-884-8080',
			'bookNow'                => 'קביעת תור',
			'whatsapp'               => 'וואטסאפ',
			'whatsappPrefill'        => 'שלום, אני מעוניין לברר',
			'wazeFloatingLabel'      => 'ניווט ב-Waze',
			'wazeBarLabel'           => 'וייז',
			'footer.quickLinks'      => 'קישורים מהירים',
			'footer.contactInfo'     => 'פרטי קשר',
			'footer.followUs'        => 'עקבו אחרינו',
			'footer.hours'           => 'שעות פעילות',
			'footer.rights'          => 'כל הזכויות שמורות',
			'footer.privacyPolicy'   => 'מדיניות פרטיות',
			'footer.accessibility'   => 'הצהרת נגישות',
			'footer.publicFeedback'  => 'תלונות הציבור',
			'hours.sundayThursday'   => 'ראשון - חמישי',
			'hours.friday'           => 'שישי',
			'hours.saturday'         => 'שבת',
			'hours.emergencyNote'    => 'שירות חירום',
			'address'                => 'בניין שער העיר, קומה 2, רחוב אל-קודס, אום אל-פחם',

			// Store.
			'storeTitle'             => 'החנות של מרכז שארה לרפואה דחופה',
			'storeEyebrow'           => 'מוצרים אורתופדיים',
			'shopSubtitle'           => 'מוצרי תמיכה, מדרסים, גרבי לחץ ועזרי הליכה לנוחות וליציבות בשגרת היום.',
			'allProducts'            => 'כל המוצרים',
			'browseAll'              => 'לכל המוצרים',
			'shopByCategory'         => 'קנייה לפי קטגוריה',
			'categoriesNav'          => 'קטגוריות מוצרים',
			'viewProducts'           => 'לצפייה במוצרים',
			'featured'               => 'מוצרים נבחרים',
			'latest'                 => 'מוצרים חדשים',
			'sale'                   => 'מבצע',
			'outOfStock'             => 'אזל מהמלאי',
			'cart'                   => 'סל הקניות',
			'storePolicies'          => 'מדיניות החנות',
			'myAccount'              => 'החשבון שלי',
			'info.title'             => 'לפני שמזמינים',
			'info.pickup.title'      => 'איסוף עצמי מהמרכז',
			'info.pickup.text'       => 'מזמינים באתר ואוספים מהמרכז שלנו באום אל-פחם.',
			'info.pay.title'         => 'תשלום באיסוף או במשלוח',
			'info.pay.text'          => 'משלמים כשמקבלים את ההזמנה: במרכז, או לשליח במשלוח עד הבית.',
			'info.vat.title'         => 'המחירים כוללים מע״מ',
			'info.vat.text'          => 'המחיר המוצג הוא המחיר הסופי. דמי משלוח, אם יש, מוצגים לפני השלמת ההזמנה.',
			'info.consult.title'     => 'התייעצו עם רופא',
			'info.consult.text'      => 'מומלץ להתייעץ עם רופא או פיזיותרפיסט לפני בחירת המוצר והשימוש בו.',
			// From shop/seed/content/strings.json.
			'consultNote'            => 'לא בטוחים איזה מוצר מתאים לכם? מומלץ להתייעץ עם רופא או פיזיותרפיסט לפני השימוש. המידע בחנות אינו מחליף ייעוץ רפואי.',
			'vatNote'                => 'המחירים סופיים וכוללים מע״מ. דמי משלוח, אם יש, מוצגים לפני השלמת ההזמנה.',
			'pickupBadge'            => 'איסוף עצמי מהמרכז באום אל-פחם',
			// WooCommerce strings that its language packs leave in English.
			'productDetails'         => 'פרטי המוצר',
			// WooCommerce labels in the store's words: the shipping row of the totals and the pagination arrows.
			'shippingRow'            => 'איסוף או משלוח',
			'prevPage'               => 'הדף הקודם',
			'nextPage'               => 'הדף הבא',
			// Description of store pages that have none of their own (meta description and social cards).
			'metaDescription'        => 'מוצרי תמיכה, מדרסים, גרבי לחץ ועזרי הליכה ממרכז שארה לרפואה דחופה, עם איסוף עצמי מהמרכז באום אל-פחם או משלוח עד הבית.',
			// Other pages.
			'notFoundTitle'          => 'הדף לא נמצא',
			'notFoundText'           => 'ייתכן שהדף הועבר או נמחק. אפשר לחזור לחנות או לחפש מוצר.',
			'backToStore'            => 'חזרה לחנות',
			'visitSite'              => 'לאתר המרכז',
			'searchLabel'            => 'חיפוש מוצר',
			'searchPlaceholder'      => 'חיפוש מוצרים',
			'searchButton'           => 'חיפוש',
			'searchResults'          => 'תוצאות חיפוש עבור: %s',
			'noResults'              => 'לא נמצאו תוצאות מתאימות. נסו מילת חיפוש אחרת.',
			'breadcrumb'             => 'נתיב ניווט',
			'emptyCartTitle'         => 'סל הקניות ריק',
			'emptyCartText'          => 'עדיין לא הוספתם מוצרים. היכנסו לחנות ובחרו את מה שמתאים לכם.',
		),

		'en' => array(
			// Site chrome (identical to the site).
			'skipLink'               => 'Skip to main content',
			'siteName'               => 'Sarah Medical Center',
			'siteShortName'          => 'Sarah Center',
			'tagline'                => 'The largest emergency and night medical services center in Umm al-Fahm and the region',
			'footerAbout'            => 'We strive to provide excellent medical services to the highest professional and human standards, including emergency and specialized care for all members of the Arab community in Umm al-Fahm and the region.',
			'nav.home'               => 'Home',
			'nav.about'              => 'About',
			'nav.services'           => 'Services',
			'nav.doctors'            => 'Our Doctors',
			'nav.news'               => 'News',
			'nav.insurance'          => 'Health Funds',
			'nav.shop'               => 'Shop',
			'nav.contact'            => 'Contact',
			'nav.booking'            => 'Book Now',
			'navAriaLabel'           => 'Menu',
			'menuButtonLabel'        => 'Menu',
			'drawerTitle'            => 'Menu',
			'closeLabel'             => 'Close',
			'languageLabel'          => 'Language',
			'quickContactGroupLabel' => 'Quick contact',
			'callNow'                => 'Call Now',
			'callAria'               => 'Call Now 04-884-8080',
			'bookNow'                => 'Book Appointment',
			'whatsapp'               => 'WhatsApp',
			'whatsappPrefill'        => 'Hello, inquiry',
			'wazeFloatingLabel'      => 'Navigate with Waze',
			'wazeBarLabel'           => 'Waze',
			'footer.quickLinks'      => 'Quick Links',
			'footer.contactInfo'     => 'Contact Info',
			'footer.followUs'        => 'Follow Us',
			'footer.hours'           => 'Hours',
			'footer.rights'          => 'All rights reserved',
			'footer.privacyPolicy'   => 'Privacy Policy',
			'footer.accessibility'   => 'Accessibility',
			'footer.publicFeedback'  => 'Public feedback',
			'hours.sundayThursday'   => 'Sunday - Thursday',
			'hours.friday'           => 'Friday',
			'hours.saturday'         => 'Saturday',
			'hours.emergencyNote'    => 'Emergency service',
			'address'                => 'City Gate Building, Floor 2, A-Kuds Street, Umm al-Fahm',

			// Store.
			'storeTitle'             => 'Sarah Medical Center Store',
			'storeEyebrow'           => 'Orthopedic products',
			'shopSubtitle'           => 'Supports, insoles, compression stockings and walking aids for more comfort and stability every day.',
			'allProducts'            => 'All Products',
			'browseAll'              => 'Browse all products',
			'shopByCategory'         => 'Shop by category',
			'categoriesNav'          => 'Product categories',
			'viewProducts'           => 'View products',
			'featured'               => 'Featured products',
			'latest'                 => 'Latest products',
			'sale'                   => 'Sale',
			'outOfStock'             => 'Out of stock',
			'cart'                   => 'Cart',
			'storePolicies'          => 'Store Policies',
			'myAccount'              => 'My Account',
			'info.title'             => 'Before you order',
			'info.pickup.title'      => 'Pickup at the center',
			'info.pickup.text'       => 'Order online and pick up at our center in Umm al-Fahm.',
			'info.pay.title'         => 'Pay on pickup or delivery',
			'info.pay.text'          => 'You pay when you receive your order: at the center, or to the courier on home delivery.',
			'info.vat.title'         => 'Prices include VAT',
			'info.vat.text'          => 'The price shown is the final price. Any delivery fee is shown before you complete your order.',
			'info.consult.title'     => 'Consult a doctor',
			'info.consult.text'      => 'We recommend consulting a doctor or physiotherapist before choosing and using a product.',
			// From shop/seed/content/strings.json.
			'consultNote'            => 'Not sure which product is right for you? We recommend consulting a doctor or physiotherapist before use. The information in this store does not replace medical advice.',
			'vatNote'                => 'Prices are final and include VAT. Any delivery fee is shown before you complete your order.',
			'pickupBadge'            => 'Pickup at our center in Umm al-Fahm',
			// WooCommerce strings that its language packs leave in English.
			'productDetails'         => 'Product details',
			// WooCommerce labels in the store's words: the shipping row of the totals and the pagination arrows.
			'shippingRow'            => 'Pickup or delivery',
			'prevPage'               => 'Previous page',
			'nextPage'               => 'Next page',
			// Description of store pages that have none of their own (meta description and social cards).
			'metaDescription'        => 'Supports, insoles, compression stockings and walking aids from Sarah Medical Center, with pickup at the center in Umm al-Fahm or home delivery.',
			// Other pages.
			'notFoundTitle'          => 'Page not found',
			'notFoundText'           => 'The page may have moved or been removed. You can go back to the store or search for a product.',
			'backToStore'            => 'Back to the store',
			'visitSite'              => 'Visit the center\'s website',
			'searchLabel'            => 'Search products',
			'searchPlaceholder'      => 'Search products',
			'searchButton'           => 'Search',
			'searchResults'          => 'Search results for: %s',
			'noResults'              => 'No matching results. Try another search term.',
			'breadcrumb'             => 'Breadcrumb',
			'emptyCartTitle'         => 'Your cart is empty',
			'emptyCartText'          => 'You have not added any products yet. Browse the store and choose what suits you.',
		),
	);

	return $strings;
}

/**
 * A string of the dictionary in the current (or given) language. Unknown keys fall back to Arabic, then to the key.
 * The result is plain text: escape it for its context.
 *
 * @param string      $key  Dictionary key.
 * @param string|null $lang Language slug; the current language when null.
 */
function sara_t( string $key, ?string $lang = null ): string {
	$strings = sara_strings();
	$lang    = $lang ?? sara_lang();
	return $strings[ $lang ][ $key ] ?? $strings['ar'][ $key ] ?? $key;
}

/**
 * Store texts that the sara-shop-core plugin also offers in Polylang's Strings translations screen (consultNote,
 * vatNote, pickupBadge). When the plugin is active its text wins, so an edit made there shows on the product page
 * too; otherwise the theme dictionary supplies the same strings.json text. Plain text: escape it for its context.
 *
 * @param string $key Dictionary key.
 */
function sara_store_string( string $key ): string {
	$plugin_keys = array(
		'consultNote' => 'consult_note',
		'vatNote'     => 'vat_note',
		'pickupBadge' => 'pickup_badge',
	);
	if ( isset( $plugin_keys[ $key ] ) && function_exists( 'sara_shop_string' ) ) {
		$text = sara_shop_string( $plugin_keys[ $key ], sara_lang() );
		if ( is_string( $text ) && '' !== trim( $text ) ) {
			return $text;
		}
	}
	return sara_t( $key );
}

/**
 * Accessible name of the header cart link, with the number of items in the grammatical form of each language.
 *
 * @param int         $count Items in the cart (sum of quantities).
 * @param string|null $lang  Language slug; the current language when null.
 */
function sara_cart_label( int $count, ?string $lang = null ): string {
	$lang  = $lang ?? sara_lang();
	$count = max( 0, $count );

	if ( 'he' === $lang ) {
		if ( 0 === $count ) {
			return 'סל הקניות ריק';
		}
		return 1 === $count ? 'סל הקניות, פריט אחד' : sprintf( 'סל הקניות, %d פריטים', $count );
	}

	if ( 'en' === $lang ) {
		if ( 0 === $count ) {
			return 'Cart, empty';
		}
		return 1 === $count ? 'Cart, 1 item' : sprintf( 'Cart, %d items', $count );
	}

	// Arabic: the counted noun changes with the number (1, 2, 3 to 10, 11 to 99, hundreds).
	if ( 0 === $count ) {
		return 'سلة التسوق فارغة';
	}
	if ( 1 === $count ) {
		return 'سلة التسوق، منتج واحد';
	}
	if ( 2 === $count ) {
		return 'سلة التسوق، منتجان';
	}
	$rest = $count % 100;
	if ( $rest >= 3 && $rest <= 10 ) {
		return sprintf( 'سلة التسوق، %d منتجات', $count );
	}
	if ( $rest >= 11 ) {
		return sprintf( 'سلة التسوق، %d منتجًا', $count );
	}
	return sprintf( 'سلة التسوق، %d منتج', $count );
}
