{{-- Large links side by side, on the homepage and the Displays page. Put <x-big-button> in it. --}}
<style>
    .big-buttons { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fill, minmax(min(100%, 17rem), 1fr)); }
    .big-button { display: flex; align-items: center; gap: 1rem; min-height: 5.5rem; padding: 1rem 1.25rem; border: 1px solid var(--gray-200); border-radius: .75rem; background-color: #fff; }
    .big-button:hover { border-color: var(--primary-600); background-color: var(--gray-50); }
    .big-button:focus-visible { outline: 2px solid var(--gray-600); outline-offset: 2px; }
    .big-button svg { flex: none; width: 2rem; height: 2rem; color: var(--primary-600); }
    .big-button strong { display: block; font-size: 1.125rem; line-height: 1.5rem; font-weight: 600; }
    .big-button small { display: block; font-size: .875rem; line-height: 1.25rem; color: var(--gray-600); }
    .dark .big-button { border-color: var(--gray-700); background-color: var(--gray-900); }
    .dark .big-button:hover { border-color: var(--primary-400); background-color: var(--gray-800); }
    .dark .big-button:focus-visible { outline-color: var(--gray-300); }
    .dark .big-button svg { color: var(--primary-400); }
    .dark .big-button small { color: var(--gray-400); }

    .big-button.big-button-main,
    .big-button.big-button-main:hover { grid-column: 1 / -1; min-height: 6.5rem; border-color: transparent; color: #fff; background-color: var(--primary-600); }
    .big-button.big-button-main:hover { background-color: var(--primary-700); }
    .big-button.big-button-main strong { font-size: 1.5rem; line-height: 2rem; }
    .big-button.big-button-main svg,
    .big-button.big-button-main small { color: #fff; }
    .big-button.big-button-main svg { width: 2.5rem; height: 2.5rem; }
</style>

<div class="big-buttons">
    {{ $slot }}
</div>
