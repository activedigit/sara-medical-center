import type { LanguageCode } from '@i18n/utils';

type Localized = Record<LanguageCode, string>;

export type BodyRegionId = 'head' | 'chest' | 'abdomen' | 'arms' | 'legs';

export interface BodyRegion {
  id: BodyRegionId;
  label: Localized;
  description: Localized;
  /** Service slugs (src/content/services) that fit this body area, most relevant first. */
  services: string[];
}

/**
 * Body areas shown in the interactive 3D body explorer on the home page.
 * Order matters: it is the order of the buttons and of the region indices used by the 3D scene.
 */
export const BODY_REGIONS: BodyRegion[] = [
  {
    id: 'head',
    label: { ar: 'الرأس والوجه', he: 'ראש ופנים', en: 'Head & face' },
    description: {
      ar: 'صداع، إصابات في الرأس، حرارة مرتفعة، ألم في الأسنان أو تورّم في الوجه. طاقم الطوارئ يفحصك فوراً، وعيادة الأسنان موجودة في المركز.',
      he: 'כאבי ראש, חבלות ראש, חום גבוה, כאבי שיניים או נפיחות בפנים. צוות המיון בודק אתכם מיד, ומרפאת השיניים נמצאת במרכז.',
      en: 'Headaches, head injuries, high fever, toothache or facial swelling. Our emergency team examines you right away, and the dental clinic is on site.',
    },
    services: ['emergency', 'dental', 'general-medicine'],
  },
  {
    id: 'chest',
    label: { ar: 'الصدر والقلب', he: 'חזה ולב', en: 'Chest & heart' },
    description: {
      ar: 'ألم في الصدر، ضيق في التنفس، خفقان أو سعال مستمر. نجري في المركز فحص إنزيم القلب (تروبونين) وتصوير أشعة للصدر.',
      he: 'כאבים בחזה, קוצר נשימה, דפיקות לב או שיעול מתמשך. אנו מבצעים במרכז בדיקת אנזים לב (טרופונין) וצילום רנטגן של החזה.',
      en: 'Chest pain, shortness of breath, palpitations or a persistent cough. We run a cardiac enzyme (troponin) test and a chest X-ray on site.',
    },
    services: ['emergency', 'blood-tests', 'xray'],
  },
  {
    id: 'abdomen',
    label: { ar: 'البطن والهضم', he: 'בטן ועיכול', en: 'Abdomen & digestion' },
    description: {
      ar: 'آلام في البطن، غثيان وتقيؤ أو علامات جفاف. فحوصات الدم السريعة تشمل تعداد الدم الكامل، إنزيمات الكبد وفحص الحمل.',
      he: 'כאבי בטן, בחילות והקאות או סימני התייבשות. בדיקות הדם המהירות כוללות ספירת דם, אנזימי כבד ובדיקת היריון.',
      en: 'Abdominal pain, nausea and vomiting, or signs of dehydration. Quick blood tests include a full blood count, liver enzymes and a pregnancy test.',
    },
    services: ['general-medicine', 'blood-tests', 'emergency'],
  },
  {
    id: 'arms',
    label: { ar: 'الذراعان واليدان', he: 'ידיים וכתפיים', en: 'Arms & hands' },
    description: {
      ar: 'كدمات، التواءات، اشتباه بكسر أو جروح تحتاج إلى خياطة. تصوير بالأشعة، تجبير وخياطة جروح في المركز دون انتظار.',
      he: 'חבלות, נקעים, חשד לשבר או חתכים שדורשים תפירה. צילום רנטגן, גבס ותפירת פצעים במרכז, בלי המתנה.',
      en: 'Bruises, sprains, a suspected fracture or cuts that need stitches. X-ray, casting and wound stitching on site, without the wait.',
    },
    services: ['fractures-suturing', 'xray', 'emergency'],
  },
  {
    id: 'legs',
    label: { ar: 'الساقان والقدمان', he: 'רגליים וכפות רגליים', en: 'Legs & feet' },
    description: {
      ar: 'التواء في الكاحل، إصابات رياضية، اشتباه بكسر أو جروح. نصوّر بالأشعة ونجبّر ونخيط الجروح فوراً.',
      he: 'נקע בקרסול, פציעות ספורט, חשד לשבר או פצעים. צילום רנטגן, קיבוע ותפירה במקום ובמהירות.',
      en: 'Ankle sprains, sports injuries, a suspected fracture or wounds. On-site X-ray, casting and stitches, fast.',
    },
    services: ['fractures-suturing', 'xray', 'emergency'],
  },
];

export const BODY_UI: Record<string, Localized> = {
  title: { ar: 'أين تشعر بالألم؟', he: 'איפה כואב?', en: 'Where does it hurt?' },
  subtitle: {
    ar: 'حرّك نموذج الجسم ثلاثي الأبعاد واضغط على المنطقة التي تزعجك لتعرف كيف نساعدك في المركز.',
    he: 'סובבו את מודל הגוף בתלת־ממד ולחצו על האזור שמטריד אתכם, כדי לראות איך נוכל לעזור במרכז.',
    en: 'Rotate the 3D body model and tap the area that bothers you to see how our center can help.',
  },
  regionsLabel: { ar: 'مناطق الجسم', he: 'אזורי הגוף', en: 'Body areas' },
  promptTitle: { ar: 'اختر منطقة من الجسم', he: 'בחרו אזור בגוף', en: 'Choose a body area' },
  promptText: {
    ar: 'اضغط على إحدى النقاط المضيئة على النموذج، أو اختر منطقة من القائمة.',
    he: 'לחצו על אחת הנקודות המאירות על המודל, או בחרו אזור מהרשימה.',
    en: 'Tap one of the glowing points on the model, or pick an area from the list.',
  },
  servicesLabel: { ar: 'الخدمات المناسبة', he: 'השירותים המתאימים', en: 'Relevant services' },
  dragHint: { ar: 'اسحب للتدوير', he: 'גררו לסיבוב', en: 'Drag to rotate' },
  reset: { ar: 'عرض الجسم كاملاً', he: 'תצוגת גוף מלא', en: 'Full body view' },
  loading: { ar: 'جارٍ تجهيز النموذج', he: 'טוען את המודל', en: 'Preparing the model' },
  unsupported: {
    ar: 'العرض ثلاثي الأبعاد غير مدعوم في هذا المتصفح. يمكنك اختيار منطقة من القائمة.',
    he: 'התצוגה בתלת־ממד אינה נתמכת בדפדפן הזה. אפשר לבחור אזור מהרשימה.',
    en: '3D view is not supported in this browser. You can still pick an area from the list.',
  },
  kidsNote: {
    ar: 'الأعراض عند طفلك؟ تعرّف على عيادة الأطفال',
    he: 'התסמינים אצל הילד? הכירו את מרפאת הילדים',
    en: 'Symptoms in your child? Meet our pediatric clinic',
  },
  disclaimer: {
    ar: 'المعلومات للتوجيه العام فقط ولا تغني عن الفحص الطبي.',
    he: 'המידע נועד להכוונה כללית בלבד ואינו מחליף בדיקה רפואית.',
    en: 'General guidance only. It does not replace a medical examination.',
  },
};
