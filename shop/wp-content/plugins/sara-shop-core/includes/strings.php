<?php
/**
 * Translatable store strings.
 *
 * Every string has bundled Arabic, Hebrew and English texts. The Arabic text is the source that Polylang knows
 * (Languages > Strings translations, group "Sara Shop"), so the client can change any language there. The seed
 * stores the Hebrew and English translations; until a translation exists, the bundled text of that language is used.
 *
 * @package SaraShopCore
 */

defined( 'ABSPATH' ) || exit;

/**
 * Bundled texts: key => array( ar, he, en ). Keep the Arabic text unchanged once the store is live:
 * translations are matched by it.
 *
 * @return array<string, array<string, string>>
 */
function sara_shop_string_defaults(): array {
	return array(
		'whatsapp_button'      => array(
			'ar' => 'أرسل لنا رسالة عبر واتساب',
			'he' => 'שלחו לנו הודעה בוואטסאפ',
			'en' => 'Send us a WhatsApp message',
		),
		'whatsapp_message'     => array(
			'ar' => 'مرحباً، قدّمت الطلب رقم {order} في متجر مركز سارة الطبي، وأودّ متابعته.',
			'he' => 'שלום, ביצעתי הזמנה מספר {order} בחנות של מרכז שארה ואשמח לקבל עדכון לגביה.',
			'en' => 'Hello, I placed order no. {order} at the Sarah Medical Center store and would like to follow up on it.',
		),
		'consult_note'         => array(
			'ar' => 'لستَ متأكداً من المنتج المناسب لك؟ ننصحك باستشارة طبيب أو أخصائي علاج طبيعي قبل الاستخدام. المعلومات في المتجر لا تغني عن الاستشارة الطبية.',
			'he' => 'לא בטוחים איזה מוצר מתאים לכם? מומלץ להתייעץ עם רופא או פיזיותרפיסט לפני השימוש. המידע בחנות אינו מחליף ייעוץ רפואי.',
			'en' => 'Not sure which product is right for you? We recommend consulting a doctor or physiotherapist before use. The information in this store does not replace medical advice.',
		),
		'vat_note'             => array(
			'ar' => 'الأسعار نهائية وتشمل ضريبة القيمة المضافة. تظهر رسوم التوصيل، إن وُجدت، قبل إتمام الطلب.',
			'he' => 'המחירים סופיים וכוללים מע״מ. דמי משלוח, אם יש, מוצגים לפני השלמת ההזמנה.',
			'en' => 'Prices are final and include VAT. Any delivery fee is shown before you complete your order.',
		),
		'pickup_badge'         => array(
			'ar' => 'استلام من مركزنا في أم الفحم',
			'he' => 'איסוף עצמי מהמרכז באום אל-פחם',
			'en' => 'Pickup at our center in Umm al-Fahm',
		),
		'price_from'           => array(
			'ar' => 'ابتداءً من %s',
			'he' => 'החל מ־%s',
			'en' => 'From %s',
		),
		'privacy_link_label'   => array(
			'ar' => 'سياسة الخصوصية',
			'he' => 'מדיניות הפרטיות',
			'en' => 'Privacy Policy',
		),
		'terms_link_label'     => array(
			'ar' => 'الشروط والأحكام',
			'he' => 'התקנון',
			'en' => 'terms and conditions',
		),
		'new_tab_note'         => array(
			'ar' => '(يُفتح في نافذة جديدة)',
			'he' => '(נפתח בחלון חדש)',
			'en' => '(opens in a new tab)',
		),
		'completed_subject'    => array(
			'ar' => 'اكتمل طلبك من {site_title}',
			'he' => 'ההזמנה מ{site_title} הושלמה',
			'en' => 'Your {site_title} order is complete',
		),
		'completed_heading'    => array(
			'ar' => 'اكتمل طلبك',
			'he' => 'ההזמנה הושלמה',
			'en' => 'Your order is complete',
		),
		'checkout_error'       => array(
			'ar' => 'حدث خطأ أثناء إرسال طلبك. قبل أن تطلب مرة أخرى، اتصل بنا على الرقم 04-884-8080 أو راسلنا عبر واتساب لنتأكد من وصوله.',
			'he' => 'משהו השתבש בשליחת ההזמנה. לפני שמזמינים שוב, התקשרו אלינו למספר 04-884-8080 או שלחו לנו הודעה בוואטסאפ כדי שנבדוק אם היא התקבלה.',
			'en' => 'Something went wrong while sending your order. Before you order again, call us at 04-884-8080 or message us on WhatsApp so we can check whether it arrived.',
		),
		'address2_label'       => array(
			'ar' => 'رقم الشقة، المدخل، الطابق',
			'he' => 'דירה, כניסה, קומה',
			'en' => 'Apartment, entrance, floor',
		),
		'address2_placeholder' => array(
			'ar' => 'رقم الشقة، المدخل، الطابق (اختياري)',
			'he' => 'דירה, כניסה, קומה (אופציונלי)',
			'en' => 'Apartment, entrance, floor (optional)',
		),
		'pickup_note_title'    => array(
			'ar' => 'تفاصيل الاستلام',
			'he' => 'פרטי האיסוף',
			'en' => 'Pickup details',
		),
		'pickup_note_address'  => array(
			'ar' => 'تستلم طلبك من مركز سارة الطبي: بناية بوابة المدينة، الطابق الثاني، شارع القدس، أم الفحم، مقابل عيادة مأوحيديت.',
			'he' => 'את ההזמנה אוספים ממרכז שארה לרפואה דחופה: בניין שער העיר, קומה 2, רחוב אל-קודס, אום אל-פחם, מול מרפאת מאוחדת.',
			'en' => 'Pick up your order from Sarah Medical Center: City Gate Building, Floor 2, A-Kuds Street, Umm al-Fahm, opposite the Meuhedet clinic.',
		),
		'pickup_note_hours'    => array(
			'ar' => 'ساعات الاستلام: الأحد - الخميس 19:00 - 01:00، الجمعة 16:00 - 01:00، السبت 08:00 - 01:00.',
			'he' => 'שעות האיסוף: ראשון - חמישי 19:00 - 01:00, שישי 16:00 - 01:00, שבת 08:00 - 01:00.',
			'en' => 'Pickup hours: Sunday - Thursday 19:00 - 01:00, Friday 16:00 - 01:00, Saturday 08:00 - 01:00.',
		),
		'pickup_note_ready'    => array(
			'ar' => 'سنبلغك عندما يصبح طلبك جاهزاً للاستلام، عادةً خلال يوم أو يومَي عمل. أحضر معك رقم الطلب.',
			'he' => 'נעדכן אתכם כשההזמנה מוכנה לאיסוף, בדרך כלל בתוך 1-2 ימי עסקים. הביאו איתכם את מספר ההזמנה.',
			'en' => 'We will let you know when your order is ready for pickup, usually within 1-2 business days. Please bring your order number.',
		),
		'pickup_note_link'     => array(
			'ar' => 'المزيد عن الاستلام والتوصيل',
			'he' => 'מידע נוסף על איסוף ומשלוחים',
			'en' => 'More about pickup and delivery',
		),
		'policies_title'       => array(
			'ar' => 'سياسات المتجر',
			'he' => 'מדיניות החנות',
			'en' => 'Store policies',
		),
		'business_line'        => array(
			'ar' => 'الجهة المشغّلة للمتجر: {name}، {id}.',
			'he' => 'החנות מופעלת על ידי {name}, {id}.',
			'en' => 'The store is operated by {name}, {id}.',
		),
		'business_id'          => array(
			'ar' => 'رقم المشتغل {id}',
			'he' => 'מספר עוסק {id}',
			'en' => 'business no. {id}',
		),
	);
}

/**
 * Keys whose texts come from shop/seed/content/strings.json (the seed checks that they still match).
 *
 * @return array<string, string> key => strings.json path.
 */
function sara_shop_string_sources(): array {
	return array(
		'whatsapp_button'      => 'whatsappThankYou.button',
		'whatsapp_message'     => 'whatsappThankYou.message',
		'consult_note'         => 'consultNote',
		'vat_note'             => 'vatNote',
		'pickup_badge'         => 'pickupBadge',
		'completed_subject'    => 'emails.completedSubject',
		'completed_heading'    => 'emails.completedHeading',
		'policies_title'       => 'emails.policiesTitle',
		'business_line'        => 'business.line',
		'business_id'          => 'business.idText',
		'checkout_error'       => 'checkout.error',
		'address2_label'       => 'checkout.address2Label',
		'address2_placeholder' => 'checkout.address2Placeholder',
		'pickup_note_title'    => 'pickupNote.title',
		'pickup_note_address'  => 'pickupNote.address',
		'pickup_note_hours'    => 'pickupNote.hours',
		'pickup_note_ready'    => 'pickupNote.ready',
		'pickup_note_link'     => 'pickupNote.link',
	);
}

/**
 * Returns a store string in a language.
 *
 * Order: the Polylang translation of the Arabic source (when one is stored), then the bundled text.
 * Theme usage: echo esc_html( sara_shop_string( 'consult_note' ) );
 *
 * @param string $key  String key, for example 'consult_note'.
 * @param string $lang Optional language slug; defaults to the current language.
 * @return string Plain text (may contain placeholders such as %s or {order}). Empty for an unknown key.
 */
function sara_shop_string( string $key, string $lang = '' ): string {
	static $cache = array();

	$defaults = sara_shop_string_defaults();
	if ( ! isset( $defaults[ $key ] ) ) {
		return '';
	}
	$lang      = sara_shop_language( $lang );
	$cache_key = $lang . '|' . $key;
	if ( isset( $cache[ $cache_key ] ) ) {
		return $cache[ $cache_key ];
	}

	$source = $defaults[ $key ]['ar'];
	$text   = $defaults[ $key ][ $lang ] ?? $source;

	if ( function_exists( 'pll_translate_string' ) && function_exists( 'PLL' ) && isset( $GLOBALS['polylang'] ) ) {
		$translated = pll_translate_string( $source, $lang );
		// A missing translation comes back as the source; Arabic itself may be edited by the client.
		if ( is_string( $translated ) && '' !== $translated && ( 'ar' === $lang || $translated !== $source ) ) {
			$text = $translated;
		}
	}

	/**
	 * Filters a store string.
	 *
	 * @param string $text Text in $lang.
	 * @param string $key  String key.
	 * @param string $lang Language slug.
	 */
	$text = (string) apply_filters( 'sara_shop_string', $text, $key, $lang );

	$cache[ $cache_key ] = $text;
	return $text;
}

/**
 * All store strings of one language: key => text.
 *
 * @param string $lang Optional language slug; defaults to the current language.
 * @return array<string, string>
 */
function sara_shop_strings( string $lang = '' ): array {
	$out = array();
	foreach ( array_keys( sara_shop_string_defaults() ) as $key ) {
		$out[ $key ] = sara_shop_string( $key, $lang );
	}
	return $out;
}

/*
 * Lists the strings in Polylang's Strings translations screen. Polylang keeps registrations only for the current
 * admin request and stores nothing, so this runs on every admin request.
 */
add_action(
	'init',
	static function () {
		if ( ! is_admin() || ! function_exists( 'pll_register_string' ) ) {
			return;
		}
		foreach ( sara_shop_string_defaults() as $key => $texts ) {
			pll_register_string( 'sara_' . $key, $texts['ar'], 'Sara Shop', mb_strlen( $texts['ar'] ) > 60 );
		}
	},
	20
);
