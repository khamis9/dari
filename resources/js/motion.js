/*
 * Motion that needs JavaScript (the rest is CSS in resources/css/app.css): the phone tab bar's sliding
 * circle and the loading bar at the top. Both do nothing with prefers-reduced-motion.
 */

const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

/* ---------- Tab bar (components/admin-nav): kept across wire:navigate with @persist ---------- */

// The slide (200ms in app.css): the page changes once the circle has arrived, because
// wire:navigate takes the persisted bar out of the page while swapping, which would cut it short.
const SLIDE_MS = 200;

const tabBar = () => document.querySelector('[data-test="tab-bar"]');

const tabLinks = (bar) => [...bar.querySelectorAll('a')];

const setCurrent = (bar, current) => {
    tabLinks(bar).forEach((link) => {
        if (link === current) {
            link.setAttribute('aria-current', 'page');
        } else {
            link.removeAttribute('aria-current');
        }
    });
};

// Column widths follow the labels, whose font can arrive late (Arabic is not preloaded): measure again then.
const tabSizes = new ResizeObserver(() => placeIndicator());

// Puts the gold circle behind the current tab's icon. Physical coordinates: measured, so RTL needs no case.
const placeIndicator = () => {
    const bar = tabBar();
    const indicator = bar?.querySelector('[data-tab-indicator]');

    if (!indicator) return;

    tabLinks(bar).forEach((link) => tabSizes.observe(link));

    // Hidden (desktop): back to the server-drawn pill until it shows again.
    if (!bar.offsetWidth) {
        bar.classList.remove('tabs-ready');

        return;
    }

    const pill = bar.querySelector('[aria-current="page"] [data-tab-pill]');

    if (!pill) {
        bar.classList.add('tabs-ready');
        delete indicator.dataset.placed;

        return;
    }

    // Appearing (first load, or from a page with no tab current): it is simply there, no slide.
    const jump = !bar.classList.contains('tabs-ready') || !indicator.dataset.placed;

    if (jump) indicator.style.transition = 'none';

    indicator.style.width = `${pill.offsetWidth}px`;
    indicator.style.transform = `translate(${pill.offsetLeft}px, ${pill.offsetTop}px)`;
    indicator.dataset.placed = 'true';
    bar.classList.add('tabs-ready');

    if (jump) {
        void indicator.offsetWidth;
        indicator.style.transition = '';
    }
};

// The persisted bar keeps its old markup: take the current tab and the unread counts from the new page.
const syncTabBar = () => {
    const bar = tabBar();
    const state = document.querySelector('[data-tab-state]');

    if (!bar || !state) return;

    const items = JSON.parse(state.dataset.tabState);

    tabLinks(bar).forEach((link, i) => {
        const item = items[i];

        if (!item) return;

        if (item.active) {
            link.setAttribute('aria-current', 'page');
        } else {
            link.removeAttribute('aria-current');
        }

        if (item.aria) {
            link.setAttribute('aria-label', item.aria);
        } else {
            link.removeAttribute('aria-label');
        }

        const badge = link.querySelector('[data-tab-badge]');

        if (badge) {
            badge.textContent = item.badge > 9 ? '9+' : item.badge;
            badge.hidden = item.badge === 0;
            if (item.badge > 0) {
                badge.setAttribute('data-test', 'unread-count');
            } else {
                badge.removeAttribute('data-test');
            }
        }
    });
};

let pendingTab = null;
let slid = false;

// A tap on a tab: slide first, then change the page.
document.addEventListener('alpine:navigate', (event) => {
    if (slid) return;

    clearTimeout(pendingTab);

    const bar = tabBar();
    const { url, history } = event.detail;

    if (history || reducedMotion.matches || !bar?.classList.contains('tabs-ready') || !bar.offsetWidth) return;

    const link = tabLinks(bar).find((a) => a.href === url.href);

    if (!link || link.hasAttribute('aria-current')) return;

    event.preventDefault();
    setCurrent(bar, link);
    placeIndicator();

    pendingTab = setTimeout(() => {
        slid = true;
        window.Livewire.navigate(url.href);
        slid = false;
    }, SLIDE_MS);
});

document.addEventListener('alpine:navigating', (event) => {
    event.detail.onSwap(() => {
        syncTabBar();
        placeIndicator();
    });
});

document.addEventListener('livewire:navigated', placeIndicator);
window.addEventListener('resize', placeIndicator);

/* ---------- Loading bar: page changes and Livewire requests that take over 150ms ---------- */

const DELAY_MS = 150;

const bar = document.createElement('div');
bar.className = 'loading-bar';
bar.dataset.test = 'loading-bar';
bar.setAttribute('aria-hidden', 'true');

let pending = 0;
let delay = null;

const start = () => {
    if (++pending > 1) return;

    delay = setTimeout(() => {
        if (reducedMotion.matches) return;

        // On <html>, so it stays when wire:navigate replaces <body>.
        if (!bar.isConnected) document.documentElement.append(bar);

        bar.classList.remove('is-loading', 'is-done');
        void bar.offsetWidth;
        bar.classList.add('is-loading');
    }, DELAY_MS);
};

const finish = () => {
    if (pending === 0 || --pending > 0) return;

    clearTimeout(delay);

    if (bar.classList.contains('is-loading')) {
        bar.classList.replace('is-loading', 'is-done');
    }
};

let navigation = null;

const navigationDone = () => {
    if (navigation === null) return;

    clearTimeout(navigation);
    navigation = null;
    finish();
};

document.addEventListener('alpine:navigate', (event) => {
    // Prevented: the tab bar is sliding first, and navigates again in a moment.
    if (event.defaultPrevented) return;

    if (navigation === null) start();
    clearTimeout(navigation);
    // A page that never arrives (offline) must not leave the bar running.
    navigation = setTimeout(navigationDone, 30000);
});

document.addEventListener('livewire:navigated', navigationDone);
window.addEventListener('offline', navigationDone);

document.addEventListener('livewire:init', () => {
    window.Livewire.interceptMessage(({ onFinish, onCancel, onError, onFailure }) => {
        let done = false;
        const once = () => {
            if (done) return;
            done = true;
            finish();
        };

        start();
        onFinish(once);
        onCancel(once);
        onError(once);
        onFailure(once);
    });
});
