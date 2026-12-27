/* Text typed or searched, shared by the pickers (phone.js, picker.js). */

// Arabic-Indic and Persian digits to 0-9, without the invisible direction marks copied along from WhatsApp.
export const latin = (value) =>
    String(value ?? '')
        .replace(/[٠-٩۰-۹]/g, (d) => String(d.charCodeAt(0) & 0x0f))
        .replace(/\p{Cf}/gu, '');

// What is searched: lower case, no accents, and Arabic written without hamzas still matches.
export const fold = (value) =>
    latin(value)
        .normalize('NFKD')
        .replace(/\p{M}/gu, '')
        .replace(/ى/g, 'ي')
        .replace(/ة/g, 'ه')
        .toLowerCase()
        .trim();
