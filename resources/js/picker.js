import { fold } from './text';

/*
 * The app's dropdown (resources/views/components/picker.blade.php): a field that opens a list, under it on
 * larger screens and as a sheet on phones. The options come in the root's data-options, so a Livewire update
 * that changes them reaches an open page. Focus stays on the list or the search box; the option the arrows are
 * on is told to screen readers with aria-activedescendant.
 */

const phone = window.matchMedia('(width < 40rem)');
const finePointer = window.matchMedia('(pointer: fine)');

const GAP = 6;
const MARGIN = 12;
const MAX_HEIGHT = 400;
const MAX_FORM_HEIGHT = 560;
const MIN_WIDTH = 260;

document.addEventListener('alpine:init', () => {
    window.Alpine.data('picker', ({ id, searchFrom, add }) => ({
        value: '',
        options: [],
        isOpen: false,
        // Drawn on the first opening only: a page can have several long lists.
        drawn: false,
        query: '',
        active: 0,
        typed: '',
        typedAt: 0,

        // "Add option"
        adding: false,
        saving: false,
        form: {},
        errors: {},

        init() {
            this.read();
            this.observer = new MutationObserver(() => this.read());
            this.observer.observe(this.$root, { attributes: true, attributeFilter: ['data-options'] });

            this.follow = () => this.isOpen && this.place();
            window.addEventListener('resize', this.follow);
            window.addEventListener('scroll', this.follow, { capture: true, passive: true });
            window.visualViewport?.addEventListener('resize', this.follow);
        },

        destroy() {
            this.observer.disconnect();
            window.removeEventListener('resize', this.follow);
            window.removeEventListener('scroll', this.follow, { capture: true });
            window.visualViewport?.removeEventListener('resize', this.follow);
        },

        read() {
            this.options = JSON.parse(this.$root.dataset.options).map((option) => ({
                ...option,
                text: fold(option.label),
                found: fold([option.label, option.detail, option.search].filter(Boolean).join(' ')),
            }));
        },

        get current() {
            return this.options.find((option) => option.value === String(this.value ?? ''));
        },

        get searchable() {
            return this.options.length > searchFrom;
        },

        get matches() {
            const words = fold(this.query).split(/\s+/).filter(Boolean);

            return words.length ? this.options.filter((option) => words.every((word) => option.found.includes(word))) : this.options;
        },

        // The matches under their headings, each knowing its place in the whole list.
        get groups() {
            if (!this.drawn) return [];

            const groups = [];
            this.matches.forEach((option, index) => {
                const name = option.group ?? '';
                if (groups.at(-1)?.name !== name) groups.push({ key: `${groups.length}-${name}`, name, items: [] });
                groups.at(-1).items.push({ ...option, index });
            });

            return groups;
        },

        get activeId() {
            return this.matches[this.active] ? `${id}-option-${this.active}` : null;
        },

        open() {
            if (this.isOpen || this.$refs.trigger.disabled) return;

            this.query = '';
            this.adding = false;
            this.drawn = true;
            this.active = Math.max(0, this.options.indexOf(this.current));
            this.isOpen = true;
            this.$refs.sheet.showModal();

            this.$nextTick(() => {
                this.place();
                this.focusList();
                this.reveal('center');
            });
        },

        close() {
            this.$refs.sheet.close();
            this.closed();
        },

        // Closed by any means: a choice, Escape, a tap outside, the phone's back gesture. The browser's own
        // "close" event comes a little later, when it may be open again.
        closed() {
            if (!this.isOpen || this.$refs.sheet.open) return;

            this.isOpen = false;
            this.adding = false;
            this.$refs.trigger.focus({ preventScroll: true });
        },

        // Not the search box on touch screens: the keyboard would cover half the list before anything is typed.
        focusList() {
            (this.searchable && finePointer.matches ? this.$refs.search : this.$refs.list).focus({ preventScroll: true });
        },

        reveal(block = 'nearest') {
            this.$nextTick(() => document.getElementById(this.activeId)?.scrollIntoView({ block }));
        },

        // Under the field, or above it when there is more room there. On phones the CSS makes it a sheet.
        place() {
            const { sheet, trigger } = this.$refs;

            if (phone.matches) {
                // Above the on-screen keyboard, which does not shrink the page on iPhones.
                const view = window.visualViewport;
                const covered = view ? Math.max(0, window.innerHeight - view.height - view.offsetTop) : 0;
                sheet.style.cssText = covered > 80 ? `margin-bottom:${covered}px;max-height:${view.height - MARGIN}px` : '';

                return;
            }

            const field = trigger.getBoundingClientRect();
            const page = document.documentElement;
            const tallest = this.adding ? MAX_FORM_HEIGHT : MAX_HEIGHT;
            const width = Math.min(Math.max(field.width, MIN_WIDTH), page.clientWidth - 2 * MARGIN);
            sheet.style.cssText = `width:${width}px;max-height:${tallest}px`;

            const wanted = sheet.offsetHeight;
            const below = page.clientHeight - field.bottom - GAP - MARGIN;
            const above = field.top - GAP - MARGIN;
            const up = wanted > below && above > below;
            const start = page.dir === 'rtl' ? field.right - width : field.left;
            const left = Math.max(MARGIN, Math.min(start, page.clientWidth - width - MARGIN));

            sheet.style.cssText = `width:${width}px;left:${left}px;max-height:${Math.max(160, Math.min(tallest, up ? above : below))}px;`
                + (up ? `bottom:${page.clientHeight - field.top + GAP}px` : `top:${field.bottom + GAP}px`);
        },

        search(text) {
            this.query = text;
            this.active = 0;
            this.reveal();
        },

        move(to) {
            this.active = Math.max(0, Math.min(this.matches.length - 1, to));
            this.reveal();
        },

        // Keys on the closed field, as on a native select.
        triggerKey(event) {
            if (['ArrowDown', 'ArrowUp'].includes(event.key)) {
                event.preventDefault();
                this.open();
            }
        },

        // Keys on the search box and on the list.
        key(event) {
            const searching = event.target === this.$refs.search;
            const steps = { ArrowDown: this.active + 1, ArrowUp: this.active - 1, PageDown: this.active + 8, PageUp: this.active - 8 };

            // In the search box these move the text cursor.
            if (!searching) Object.assign(steps, { Home: 0, End: this.matches.length - 1 });

            if (event.key === 'Escape') {
                // Browsers would only empty the search box first.
                event.preventDefault();
                this.close();
            } else if (event.key in steps) {
                event.preventDefault();
                this.move(steps[event.key]);
            } else if (event.key === 'Enter' || (event.key === ' ' && !searching && !this.typing())) {
                event.preventDefault();
                if (this.matches[this.active]) this.choose(this.matches[this.active].value);
            } else if (!searching && event.key.length === 1 && !event.ctrlKey && !event.metaKey && !event.altKey) {
                event.preventDefault();
                this.type(event.key);
            }
        },

        typing() {
            return this.typed !== '' && Date.now() - this.typedAt < 700;
        },

        // Letters typed on the list go to the next option that starts with them.
        type(letter) {
            this.typed = this.typing() ? this.typed + letter : letter;
            this.typedAt = Date.now();

            const text = fold(this.typed);
            const from = this.typed.length === 1 ? this.active + 1 : this.active;
            const inOrder = this.matches.map((_, i) => (from + i) % this.matches.length);
            const found = inOrder.find((i) => this.matches[i].text.startsWith(text));

            if (found !== undefined) this.move(found);
        },

        choose(value) {
            this.value = value;
            this.close();
        },

        /* ---------- "Add option" ---------- */

        // The text searched for is most often the name to add.
        startAdding() {
            const name = this.query.trim();
            const arabic = /\p{Script=Arabic}/u.test(name);

            this.form = { name_en: arabic ? '' : name, name_ar: arabic ? name : '', ...add.defaults };
            this.errors = {};
            this.adding = true;
            this.$nextTick(() => {
                this.place();
                this.$refs[arabic ? 'nameAr' : 'nameEn'].focus();
            });
        },

        stopAdding() {
            this.adding = false;
            this.$nextTick(() => {
                this.place();
                this.focusList();
            });
        },

        async save() {
            if (this.saving) return;

            this.saving = true;
            this.errors = {};

            try {
                // The server adds it and chooses it in the form (App\Livewire\Concerns\AddsOptions).
                const { errors } = await this.$wire.addOption(add.field, this.form);

                if (errors) {
                    this.errors = errors;
                    this.$nextTick(() => {
                        this.place();
                        this.$refs.form.querySelector('[aria-invalid="true"]')?.focus();
                    });
                } else {
                    this.close();
                }
            } finally {
                this.saving = false;
            }
        },
    }));
});
