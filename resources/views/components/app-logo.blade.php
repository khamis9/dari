{{--
    The Dari mark in the header: black and gold in light mode, white and gold in dark mode, same box.
    The SVGs are cropped to the mark (420 x 297), so each image simply fills the box.
--}}
<span {{ $attributes->class('relative inline-block shrink-0') }}>
    <img src="/brand/dari/dari-mark.svg" alt="" width="420" height="297" class="size-full object-contain dark:hidden">
    <img src="/brand/dari/dari-mark-white.svg" alt="" width="420" height="297" class="hidden size-full object-contain dark:block">
</span>
