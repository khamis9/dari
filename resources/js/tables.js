/*
 * Desktop tables (resources/views/components/data-table.blade.php): search as you type, sort by a column
 * header, and a whole row that opens its page. Everything happens in the browser: the rows are already there.
 *
 * Each row: data-search="text to match", data-sort='{"column": value}' (numbers sort as numbers),
 * and data-href to open on click.
 */

// Lower case, Latin digits (Arabic-Indic digits typed on an Arabic keyboard match too), no accents.
const normalize = (value) =>
    String(value ?? '')
        .replace(/[٠-٩]/g, (d) => String(d.charCodeAt(0) - 0x0660))
        .replace(/[۰-۹]/g, (d) => String(d.charCodeAt(0) - 0x06f0))
        .normalize('NFKD')
        .replace(/[̀-ͯ]/g, '')
        .toLowerCase();

const applySidebarState = () => {
    let collapsed = false;

    try {
        collapsed = localStorage.getItem('dari.sidebar') === 'collapsed';
    } catch {
        // Private mode: open.
    }

    document.documentElement.classList.toggle('sidebar-collapsed', collapsed);

    return collapsed;
};

document.addEventListener('livewire:navigated', applySidebarState);

document.addEventListener('alpine:init', () => {
    window.Alpine.data('dataTable', (sortKey = null, sortDir = 'asc') => ({
        sortKey,
        sortDir,
        query: '',
        shown: null,

        init() {
            if (this.sortKey) this.sort();
        },

        rows() {
            return [...this.$refs.body.querySelectorAll(':scope > tr[data-sort]')];
        },

        sortBy(key) {
            this.sortDir = this.sortKey === key && this.sortDir === 'asc' ? 'desc' : 'asc';
            this.sortKey = key;
            this.sort();
        },

        sort() {
            const key = this.sortKey;
            const dir = this.sortDir === 'asc' ? 1 : -1;
            const collator = new Intl.Collator(document.documentElement.lang || undefined, { numeric: true, sensitivity: 'base' });
            const value = (row) => (row._sort ??= JSON.parse(row.dataset.sort || '{}'))[key];

            const sorted = this.rows()
                .map((row, index) => ({ row, index, value: value(row) }))
                .sort((a, b) => {
                    // Empty values last, whichever the direction.
                    const emptyA = a.value === null || a.value === undefined || a.value === '';
                    const emptyB = b.value === null || b.value === undefined || b.value === '';
                    if (emptyA !== emptyB) return emptyA ? 1 : -1;

                    const order = typeof a.value === 'number' && typeof b.value === 'number'
                        ? a.value - b.value
                        : collator.compare(String(a.value), String(b.value));

                    return order * dir || a.index - b.index;
                });

            const body = this.$refs.body;
            const empty = body.querySelector(':scope > tr[data-empty]');
            sorted.forEach(({ row }) => body.insertBefore(row, empty));
        },

        // aria-sort of a column header.
        ariaSort(key) {
            if (this.sortKey !== key) return 'none';

            return this.sortDir === 'asc' ? 'ascending' : 'descending';
        },

        // Every word typed must appear in the row (name, phone, unit...), in any order.
        // kind: only rows of that data-kind ('all' or empty: every row).
        filter(query, kind = null) {
            const words = normalize(query).split(/\s+/).filter(Boolean);
            const anyKind = !kind || kind === 'all';
            let shown = 0;

            this.rows().forEach((row) => {
                const text = (row._search ??= normalize(row.dataset.search));
                const match = (anyKind || row.dataset.kind === kind) && words.every((word) => text.includes(word));
                row.hidden = !match;
                if (match) shown++;
            });

            this.shown = words.length || !anyKind ? shown : null;
        },

        // A click anywhere on a row opens it, except on its own links and buttons. Ctrl / ⌘ opens a new tab.
        open(event) {
            const row = event.target.closest('tr[data-href]');
            if (!row || event.target.closest('a, button, input, label, select, textarea')) return;
            if (window.getSelection()?.toString()) return;

            if (event.ctrlKey || event.metaKey) {
                window.open(row.dataset.href, '_blank');
            } else if (row.hasAttribute('data-reload')) {
                window.location.assign(row.dataset.href);
            } else {
                window.Livewire.navigate(row.dataset.href);
            }
        },
    }));

    // Sidebar collapsed to icons: remembered on this computer. The class on <html> is set before the page
    // paints (partials/head), and again after each wire:navigate (which replaces <html>'s attributes).
    window.Alpine.data('sidebar', () => ({
        collapsed: applySidebarState(),
        animating: null,

        toggle() {
            // Animate this change only: after a wire:navigate the class is put back without a transition.
            clearTimeout(this.animating);
            document.documentElement.classList.add('sidebar-animating');
            this.animating = setTimeout(() => document.documentElement.classList.remove('sidebar-animating'), 250);

            this.collapsed = !this.collapsed;
            document.documentElement.classList.toggle('sidebar-collapsed', this.collapsed);

            try {
                localStorage.setItem('dari.sidebar', this.collapsed ? 'collapsed' : 'open');
            } catch {
                // Private mode: it just won't be remembered.
            }
        },
    }));
});
