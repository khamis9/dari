/*
 * Announcement photos: the swipeable gallery with its full-screen viewer
 * (resources/views/components/photo-gallery.blade.php) and the before / after slider (before-after.blade.php).
 */

document.addEventListener('alpine:init', () => {
    window.Alpine.data('photoGallery', () => ({
        index: 0,

        // The slide in view. scrollLeft is negative in right-to-left pages.
        at(strip) {
            return Math.round(Math.abs(strip.scrollLeft) / (strip.clientWidth || 1));
        },

        show(strip, index) {
            const sign = getComputedStyle(strip).direction === 'rtl' ? -1 : 1;

            strip.scrollTo({ left: sign * index * strip.clientWidth, behavior: 'instant' });
        },

        open(index) {
            this.$refs.viewer.showModal();
            document.documentElement.style.overflow = 'hidden';
            this.show(this.$refs.full, index);
            this.index = index;
        },

        // Left and right arrow keys: "left" is the next photo in right-to-left pages.
        step(direction) {
            const full = this.$refs.full;
            const forward = getComputedStyle(full).direction === 'rtl' ? -direction : direction;

            this.show(full, Math.max(0, Math.min(full.children.length - 1, this.index + forward)));
        },

        // Leave the page's strip on the photo the viewer was left on.
        closed() {
            document.documentElement.style.overflow = '';
            this.show(this.$refs.strip, this.index);
        },

        destroy() {
            document.documentElement.style.overflow = '';
        },
    }));

    window.Alpine.data('compare', () => ({
        position: 50,

        start(event) {
            this.$root.setPointerCapture(event.pointerId);
            this.drag(event);
        },

        move(event) {
            if (this.$root.hasPointerCapture(event.pointerId)) this.drag(event);
        },

        // Measured from the start side: the right edge in right-to-left pages.
        drag(event) {
            const frame = this.$root.getBoundingClientRect();
            const rtl = getComputedStyle(this.$root).direction === 'rtl';
            const x = rtl ? frame.right - event.clientX : event.clientX - frame.left;

            this.position = Math.max(0, Math.min(100, (x / frame.width) * 100));
        },
    }));
});
