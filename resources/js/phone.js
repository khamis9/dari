/*
 * Phone country picker (resources/views/components/phone-input.blade.php). The form's value stays what it
 * always was: a Lebanese number as typed ("03 123 456"), any other with its code ("+965 5123 4567").
 * The server stores and checks it (User::normalizePhone, App\Support\DialCountries).
 */

const DEFAULT = 'LB';

// Arabic-Indic and Persian digits to 0-9, without the invisible direction marks copied along from WhatsApp.
const latin = (value) =>
    String(value ?? '')
        .replace(/[٠-٩۰-۹]/g, (d) => String(d.charCodeAt(0) & 0x0f))
        .replace(/\p{Cf}/gu, '');

const international = /^\s*(\+|00)/;

// What is searched: lower case, no accents, and Arabic written without hamzas still matches.
const fold = (value) =>
    latin(value)
        .normalize('NFKD')
        .replace(/\p{M}/gu, '')
        .replace(/ى/g, 'ي')
        .replace(/ة/g, 'ه')
        .toLowerCase()
        .trim();

document.addEventListener('alpine:init', () => {
    window.Alpine.data('phoneInput', (countries) => ({
        value: '',
        iso: DEFAULT,
        national: '',
        search: '',
        // The country picked by hand is kept; a typed + or 00 chooses again.
        picked: false,
        sent: '',
        sorted: [],

        init() {
            const collator = new Intl.Collator(document.documentElement.lang || undefined);
            this.sorted = [...countries].sort((a, b) => collator.compare(a.name, b.name));

            this.read(this.value);
            // Changed by the server (editing an account, a form reset).
            this.$watch('value', (value) => value !== this.sent && this.read(value));
        },

        get country() {
            return countries.find((c) => c.iso === this.iso);
        },

        get matches() {
            const query = fold(this.search);
            const digits = query.replace(/^(\+|00)/, '');

            if (!query) return this.sorted;

            return this.sorted.filter((c) =>
                /^\d+$/.test(digits) ? c.code.startsWith(digits) : fold(c.name).includes(query) || c.iso.toLowerCase() === query,
            );
        },

        // The flag emoji is the two letters of the country as "regional indicator" characters.
        flag(iso) {
            return String.fromCodePoint(...[...iso].map((letter) => 0x1f1a5 + letter.charCodeAt(0)));
        },

        read(value) {
            this.sent = value;
            this.iso = DEFAULT;
            this.picked = false;
            this.national = latin(value);
            this.detect();
        },

        // "+965 5123..." switches to Kuwait and leaves "5123..." in the field.
        detect() {
            if (!international.test(this.national)) return false;

            const rest = this.national.replace(international, '').replace('(0)', '').trimStart();
            // Dial codes never start one another, so the first that fits is the only one.
            const country = countries.find((c) => c.main && rest.replace(/\D/g, '').startsWith(c.code));

            if (!country) return false;

            // Skip the code's digits, and the punctuation after them.
            let left = country.code.length;
            let at = 0;
            while (left > 0) {
                if (/\d/.test(rest[at])) left--;
                at++;
            }

            this.iso = country.iso;
            this.picked = false;
            this.national = rest.slice(at).replace(/^[\s\-.)]+/, '');
            this.refine();

            return true;
        },

        // Countries sharing a code are told apart by the area code: +1 876 is Jamaica.
        refine() {
            const digits = this.national.replace(/\D/g, '');
            const shared = countries.filter((c) => c.code === this.country.code);

            if (this.picked || shared.length < 2 || !digits) return;

            const match = shared.find((c) => c.area && new RegExp(`^(?:${c.area})`).test(digits));
            this.iso = (match ?? shared.find((c) => c.main)).iso;
        },

        typed(input) {
            this.national = latin(input);
            if (!this.detect()) this.refine();
            this.send();
        },

        send() {
            const number = this.national.trim();
            let value = number;

            if (number && this.iso !== DEFAULT && !international.test(number)) {
                value = `+${this.country.code} ${this.withoutTrunk(number)}`;
            }

            this.sent = value;
            this.value = value;
        },

        // The 0 (or 1, or 8) dialled inside a country is not part of its international number.
        withoutTrunk(number) {
            const { trunk, lengths } = this.country;
            const digits = number.replace(/\D/g, '');

            if (!trunk || !digits.startsWith(trunk)) return number;
            if (trunk !== '0' && digits.length <= Math.max(...lengths)) return number;

            return digits.slice(trunk.length);
        },

        open() {
            this.search = '';
            this.$refs.sheet.showModal();

            this.$nextTick(() => {
                this.$refs.sheet.querySelector('[aria-selected="true"]')?.scrollIntoView({ block: 'center' });

                // Not on touch screens: the keyboard would cover half the list before anything is typed.
                if (window.matchMedia('(pointer: fine)').matches) this.$refs.search.focus();
            });
        },

        close() {
            this.$refs.sheet.close();
        },

        choose(iso) {
            this.iso = iso;
            this.picked = true;
            if (international.test(this.national)) this.national = '';
            this.send();
            this.close();
            this.$root.querySelector('input[type="tel"]').focus();
        },
    }));
});
