{{--
    The client's mark (Lebanese United) in the header: black ring in light mode, white ring in dark mode, same box.
    The SVGs draw the mark inside a square 827x827 canvas (mark bounds x 73.7, y 20.3, 698 x 785), so each image is
    sized and offset in percent of the box to crop that padding: the mark fills the box as the cropped PNGs did.
--}}
<span {{ $attributes->class('relative inline-block shrink-0 overflow-hidden') }}>
    <img src="/brand/luc-mark.svg" alt="" width="827" height="827" class="absolute top-[-2.59%] left-[-10.56%] h-[105.35%] w-[118.48%] max-w-none object-contain dark:hidden">
    <img src="/brand/luc-mark-white.svg" alt="" width="827" height="827" class="absolute top-[-2.59%] left-[-10.56%] hidden h-[105.35%] w-[118.48%] max-w-none object-contain dark:block">
</span>
