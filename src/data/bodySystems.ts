import type { LanguageCode } from '@i18n/languages';

type Localized = Record<LanguageCode, string>;

export type BodySystemId = 'heart' | 'circulation' | 'lungs' | 'nervous' | 'skeleton' | 'digestive';

export interface BodySystem {
  id: BodySystemId;
  /** Healthicons icon name */
  icon: string;
  label: Localized;
  description: Localized;
  /** Three short figures shown under the description. */
  facts: Array<{ value: Localized; label: Localized }>;
  /** Colour key for the hologram, where colours carry meaning. */
  legend?: Array<{ color: string; label: Localized }>;
}

const same = (value: string): Localized => ({ ar: value, he: value, en: value });

/**
 * Body systems shown in the interactive 3D body on the home page.
 * Order matters: it is the order of the buttons and of the system indices used by the 3D scene
 * (src/scripts/body-explorer/systems.ts).
 */
export const BODY_SYSTEMS: BodySystem[] = [
  {
    id: 'heart',
    icon: 'heart-organ-outline',
    label: { ar: 'القلب', he: 'הלב', en: 'Heart' },
    description: {
      ar: 'عضلة بحجم قبضة اليد تقريباً، تنقبض وتنبسط دون توقف لتضخ الدم إلى كل أنحاء الجسم. يتكوّن من أربع حجرات: أذينان يستقبلان الدم وبطينان يدفعانه إلى الرئتين وإلى باقي الجسم.',
      he: 'שריר בגודל אגרוף בערך, שמתכווץ ומתרפה בלי הפסקה ומזרים דם לכל חלקי הגוף. הוא בנוי מארבעה חללים: שתי עליות שקולטות את הדם ושני חדרים שדוחפים אותו לריאות ולשאר הגוף.',
      en: 'A muscle about the size of a fist that contracts and relaxes nonstop to pump blood around the body. It has four chambers: two atria that receive blood and two ventricles that push it to the lungs and to the rest of the body.',
    },
    facts: [
      { value: same('100,000'), label: { ar: 'نبضة تقريباً في اليوم', he: 'פעימות בערך ביום', en: 'beats a day, roughly' } },
      { value: same('60-100'), label: { ar: 'نبضة في الدقيقة أثناء الراحة', he: 'פעימות בדקה במנוחה', en: 'beats a minute at rest' } },
      { value: { ar: '300 غرام', he: '300 גרם', en: '300 g' }, label: { ar: 'وزن القلب تقريباً', he: 'משקל הלב בערך', en: 'average weight' } },
    ],
  },
  {
    id: 'circulation',
    icon: 'blood-vessel-outline',
    label: { ar: 'الدورة الدموية', he: 'מחזור הדם', en: 'Blood circulation' },
    description: {
      ar: 'شبكة من الأوعية تنقل الدم في دورتين: الدورة الكبرى تحمل الدم الغني بالأكسجين من القلب عبر الشرايين إلى أعضاء الجسم وتعيده عبر الأوردة، والدورة الصغرى تمرّ به عبر الرئتين ليتزوّد بالأكسجين من جديد.',
      he: 'רשת של כלי דם שמובילה את הדם בשני מעגלים: המחזור הגדול נושא דם עשיר בחמצן מהלב דרך העורקים לאיברי הגוף ומחזיר אותו דרך הוורידים, והמחזור הקטן מעביר אותו דרך הריאות כדי להיטען שוב בחמצן.',
      en: 'A network of vessels that moves blood in two loops: the systemic loop carries oxygen-rich blood from the heart through the arteries to the organs and brings it back through the veins, and the pulmonary loop sends it through the lungs to pick up fresh oxygen.',
    },
    facts: [
      { value: { ar: '100,000 كم', he: '100,000 ק"מ', en: '100,000 km' }, label: { ar: 'طول الأوعية الدموية تقريباً', he: 'האורך המשוער של כלי הדם', en: 'of blood vessels, roughly' } },
      { value: { ar: '60 ثانية', he: '60 שניות', en: '60 sec' }, label: { ar: 'تقريباً لتكمل قطرة الدم دورة كاملة', he: 'בערך כדי שהדם ישלים סיבוב מלא', en: 'for blood to make a full circuit, roughly' } },
      { value: { ar: '5 لترات', he: '5 ליטר', en: '5 L' }, label: { ar: 'كمية الدم لدى الشخص البالغ', he: 'נפח הדם אצל אדם בוגר', en: 'of blood in an adult body' } },
    ],
    legend: [
      { color: '#E8C586', label: { ar: 'دم غني بالأكسجين', he: 'דם עשיר בחמצן', en: 'Oxygen-rich blood' } },
      { color: '#92D3D5', label: { ar: 'دم فقير بالأكسجين', he: 'דם דל בחמצן', en: 'Oxygen-poor blood' } },
    ],
  },
  {
    id: 'lungs',
    icon: 'lungs-outline',
    label: { ar: 'الرئتان', he: 'הריאות', en: 'Lungs' },
    description: {
      ar: 'يدخل الهواء عبر القصبة الهوائية ثم يتفرّع في شعب أدق فأدق حتى يصل إلى ملايين الحويصلات الهوائية، وهناك ينتقل الأكسجين إلى الدم ويخرج ثاني أكسيد الكربون مع الزفير.',
      he: 'האוויר נכנס דרך קנה הנשימה ומתפצל לסימפונות דקים יותר ויותר עד למיליוני נאדיות, ושם החמצן עובר לדם והפחמן הדו־חמצני יוצא בנשיפה.',
      en: 'Air enters through the windpipe and branches into ever finer airways down to millions of tiny air sacs (alveoli), where oxygen passes into the blood and carbon dioxide leaves with each breath out.',
    },
    facts: [
      { value: same('12-20'), label: { ar: 'نفَساً في الدقيقة أثناء الراحة', he: 'נשימות בדקה במנוחה', en: 'breaths a minute at rest' } },
      { value: { ar: '70 م²', he: '70 מ"ר', en: '70 m²' }, label: { ar: 'مساحة سطح الحويصلات الهوائية تقريباً', he: 'שטח הפנים המשוער של הנאדיות', en: 'of alveolar surface, roughly' } },
      { value: { ar: '11,000 لتر', he: '11,000 ליטר', en: '11,000 L' }, label: { ar: 'من الهواء نتنفسها يومياً تقريباً', he: 'אוויר שאנו נושמים ביום, בערך', en: 'of air breathed every day, roughly' } },
    ],
  },
  {
    id: 'nervous',
    icon: 'neurology-outline',
    label: { ar: 'الدماغ والأعصاب', he: 'המוח והעצבים', en: 'Brain & nerves' },
    description: {
      ar: 'الدماغ هو مركز التحكم في الجسم، ومنه ينزل الحبل الشوكي داخل العمود الفقري لتتفرّع الأعصاب إلى كل عضو. تنقل الأعصاب الإشارات في الاتجاهين: أوامر الحركة من الدماغ، والإحساس من الجسم إليه.',
      he: 'המוח הוא מרכז הבקרה של הגוף. ממנו יורד חוט השדרה בתוך עמוד השדרה, וממנו מתפצלים עצבים לכל איבר. העצבים מעבירים אותות בשני הכיוונים: פקודות תנועה מהמוח ותחושות מהגוף אליו.',
      en: "The brain is the body's control center. The spinal cord runs down from it inside the spine, and nerves branch out to every organ, carrying signals both ways: movement commands from the brain and sensations back to it.",
    },
    facts: [
      { value: { ar: '86 مليار', he: '86 מיליארד', en: '86 billion' }, label: { ar: 'خلية عصبية في الدماغ تقريباً', he: 'תאי עצב במוח, בערך', en: 'nerve cells in the brain, roughly' } },
      { value: same('20%'), label: { ar: 'من طاقة الجسم يستهلكها الدماغ', he: 'מאנרגיית הגוף מנוצלים במוח', en: "of the body's energy is used by the brain" } },
      { value: { ar: '120 م/ث', he: '120 מ׳/ש׳', en: '120 m/s' }, label: { ar: 'أقصى سرعة لانتقال الإشارة العصبية تقريباً', he: 'מהירות מרבית משוערת של אות עצבי', en: 'top speed of a nerve signal, roughly' } },
    ],
  },
  {
    id: 'skeleton',
    icon: 'skeleton-outline',
    label: { ar: 'الهيكل العظمي', he: 'השלד', en: 'Skeleton' },
    description: {
      ar: 'يمنح الجسم شكله ويحمي أعضاءه الحساسة: الجمجمة تحمي الدماغ والقفص الصدري يحمي القلب والرئتين. والعظام نسيج حيّ يتجدّد باستمرار، وفي نخاعها تُصنع خلايا الدم.',
      he: 'השלד נותן לגוף את צורתו ומגן על איברים רגישים: הגולגולת מגינה על המוח ובית החזה על הלב והריאות. העצמות הן רקמה חיה שמתחדשת כל הזמן, ובמח העצם שבתוכן נוצרים תאי הדם.',
      en: 'It gives the body its shape and protects delicate organs: the skull guards the brain and the rib cage shields the heart and lungs. Bone is living tissue that keeps renewing itself, and blood cells are made in its marrow.',
    },
    facts: [
      { value: same('206'), label: { ar: 'عظمة في جسم الإنسان البالغ', he: 'עצמות בגוף אדם בוגר', en: 'bones in the adult body' } },
      { value: same('106'), label: { ar: 'منها في اليدين والقدمين، أي أكثر من النصف', he: 'מהן בכפות הידיים והרגליים, יותר ממחצית', en: 'of them are in the hands and feet, more than half' } },
      { value: same('300'), label: { ar: 'عظمة تقريباً عند الولادة، يندمج بعضها مع النمو', he: 'עצמות בערך אצל תינוק, וחלקן מתאחות עם הגדילה', en: 'bones at birth, roughly; some fuse as we grow' } },
    ],
  },
  {
    id: 'digestive',
    icon: 'stomach-outline',
    label: { ar: 'الجهاز الهضمي', he: 'מערכת העיכול', en: 'Digestive system' },
    description: {
      ar: 'يبدأ من الفم ويمرّ بالمريء والمعدة والأمعاء الدقيقة ثم الغليظة. يفكّك الطعام إلى عناصر بسيطة يمتصّها الدم، ويساعده الكبد والبنكرياس بالعصارات الهاضمة.',
      he: 'היא מתחילה בפה ועוברת דרך הוושט, הקיבה, המעי הדק והמעי הגס. היא מפרקת את המזון לרכיבים פשוטים שנספגים בדם, והכבד והלבלב מסייעים לה במיצי עיכול.',
      en: 'It starts at the mouth and runs through the esophagus, stomach, small intestine and large intestine, breaking food down into simple nutrients the blood can absorb, with digestive juices from the liver and pancreas.',
    },
    facts: [
      { value: { ar: '9 أمتار', he: '9 מטרים', en: '9 m' }, label: { ar: 'طول القناة الهضمية تقريباً', he: 'אורך מערכת העיכול, בערך', en: 'length of the digestive tract, roughly' } },
      { value: { ar: '30 م²', he: '30 מ"ר', en: '30 m²' }, label: { ar: 'مساحة السطح الداخلي للأمعاء تقريباً', he: 'שטח הפנים הפנימי של המעיים, בערך', en: 'inner surface area of the gut, roughly' } },
      { value: { ar: '24-72 ساعة', he: '24-72 שעות', en: '24-72 h' }, label: { ar: 'مدة مرور الطعام في الجهاز الهضمي عادة', he: 'משך המעבר של המזון במערכת, בדרך כלל', en: 'usual time for food to pass through' } },
    ],
  },
];

export const BODY_UI: Record<string, Localized> = {
  title: { ar: 'اكتشف جسم الإنسان', he: 'גלו את גוף האדם', en: 'Explore the human body' },
  subtitle: {
    ar: 'نموذج ثلاثي الأبعاد تفاعلي: شاهد القلب ينبض والدم يجري في الشرايين والأوردة، واستكشف الرئتين والدماغ والهيكل العظمي والجهاز الهضمي.',
    he: 'מודל תלת־ממדי אינטראקטיבי: ראו את הלב פועם ואת הדם זורם בעורקים ובוורידים, וגלו את הריאות, המוח, השלד ומערכת העיכול.',
    en: 'An interactive 3D model: watch the heart beat and blood flow through the arteries and veins, then explore the lungs, brain, skeleton and digestive system.',
  },
  systemsLabel: { ar: 'أجهزة الجسم', he: 'מערכות הגוף', en: 'Body systems' },
  promptTitle: { ar: 'اختر جهازاً لاستكشافه', he: 'בחרו מערכת לחקור', en: 'Choose a system to explore' },
  promptText: {
    ar: 'اضغط على إحدى النقاط المضيئة على النموذج أو اختر من القائمة، واسحب النموذج لتدويره.',
    he: 'לחצו על אחת הנקודות המאירות במודל או בחרו מהרשימה, וגררו את המודל כדי לסובב אותו.',
    en: 'Tap a glowing point on the model or pick from the list, and drag the model to turn it.',
  },
  factsLabel: { ar: 'حقائق سريعة', he: 'עובדות מהירות', en: 'Quick facts' },
  dragHint: { ar: 'اسحب للتدوير', he: 'גררו לסיבוב', en: 'Drag to rotate' },
  reset: { ar: 'عرض الجسم كاملاً', he: 'תצוגת גוף מלא', en: 'Full body view' },
  loading: { ar: 'جارٍ تجهيز النموذج', he: 'טוען את המודל', en: 'Preparing the model' },
  unsupported: {
    ar: 'العرض ثلاثي الأبعاد غير متاح في هذا المتصفح. يمكنك اختيار جهاز من القائمة.',
    he: 'התצוגה בתלת־ממד אינה זמינה בדפדפן הזה. אפשר לבחור מערכת מהרשימה.',
    en: '3D view is not available in this browser. You can still pick a system from the list.',
  },
  disclaimer: {
    ar: 'نموذج توضيحي مبسّط لأغراض تعليمية، والأرقام تقريبية لشخص بالغ.',
    he: 'מודל המחשה מפושט למטרות לימוד, והנתונים משוערים לאדם בוגר.',
    en: 'A simplified illustrative model for learning. Figures are approximate, for an adult.',
  },
};
