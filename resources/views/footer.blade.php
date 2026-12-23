{{-- The line at the bottom of every staff page. The login page leaves it out, so strangers can't see the version. --}}
@auth
    <style>
        .app-footer { padding: 1rem; text-align: center; font-size: .75rem; color: var(--gray-500); }
        .dark .app-footer { color: var(--gray-400); }
    </style>
    <footer class="app-footer">Version {{ config('app.version') }}</footer>
@endauth
