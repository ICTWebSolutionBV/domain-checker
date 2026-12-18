import { ref } from 'vue'

// Language of the mail-check module (en | nl), English by default, set once per page from the `lang` prop.
export const locale = ref('en')

export function setMailCheckLocale(lang) {
    locale.value = lang === 'nl' ? 'nl' : 'en'
}

// Inline pair keeps each UI string next to its translation: t('Opnieuw scannen', 'Scan again').
// ponytail: fine for the design variants; move to a key-based dictionary once one variant is chosen.
export const t = (nl, en) => (locale.value === 'en' ? en : nl)

export const intlLocale = () => (locale.value === 'en' ? 'en-GB' : 'nl-NL')
