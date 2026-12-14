// Base path of the deployment without a trailing slash ('' at the root of saramedical.co.il)
const BASE = import.meta.env.BASE_URL.replace(/\/$/, '');

export const SITE = {
  // Origin + base path of the current deployment
  url: `${import.meta.env.SITE.replace(/\/$/, '')}${BASE}`,
  name: {
    ar: 'مركز سارة الطبي',
    he: 'מרכז שארה לרפואה דחופה',
    en: 'Sarah Medical Center',
  },
  shortName: {
    ar: 'مركز سارة',
    he: 'מרכז שארה',
    en: 'Sarah Center',
  },
  phone: {
    display: '04-884-8080',
    intl: '+97248848080',
    tel: 'tel:+97248848080',
  },
  whatsapp: {
    number: '97248848080',
    link: 'https://wa.me/97248848080',
  },
  email: 'info@saramedical.co.il',
  address: {
    ar: 'بناية بوابة المدينة، الطابق الثاني، شارع القدس، أم الفحم',
    he: 'בניין שער העיר, קומה 2, רחוב אל-קודס, אום אל-פחם',
    en: 'City Gate Building, Floor 2, A-Kuds Street, Umm al-Fahm',
    street: 'A-Kuds Street, City Gate Building, Floor 2',
    locality: { ar: 'أم الفحم', he: 'אום אל-פחם', en: 'Umm al-Fahm' },
    country: 'IL',
  },
  geo: {
    latitude: 32.532028,
    longitude: 35.1514998,
  },
  social: {
    facebook: 'https://www.facebook.com/SarahMCenter/',
  },
  hours: [
    { day: 'sun', label: 'sundayThursday', open: '19:00', close: '01:00' },
    { day: 'mon', label: 'sundayThursday', open: '19:00', close: '01:00' },
    { day: 'tue', label: 'sundayThursday', open: '19:00', close: '01:00' },
    { day: 'wed', label: 'sundayThursday', open: '19:00', close: '01:00' },
    { day: 'thu', label: 'sundayThursday', open: '19:00', close: '01:00' },
    { day: 'fri', label: 'friday', open: '16:00', close: '01:00' },
    { day: 'sat', label: 'saturday', open: '08:00', close: '01:00' },
  ] as const,
  defaultOgImage: `${BASE}/og-image.jpg`,
} as const;
