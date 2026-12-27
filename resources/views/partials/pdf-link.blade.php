{{-- The attributes of a PDF link in a list: the app's language, or the one chosen above the list (x-pdf-lang, pdfLang). --}}
href="{{ $urls[app()->getLocale()] }}" x-bind:href="pdfLang === 'ar' ? '{{ $urls['ar'] }}' : '{{ $urls['en'] }}'"
