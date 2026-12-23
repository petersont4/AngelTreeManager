{{-- Adds to Filament's own styles. The colors come from App\Enums\ColorScheme. --}}
<style>
    /* The bar at the top, and the logo row of the menu on a phone. */
    .fi-body .fi-topbar,
    .fi-body.fi-body-has-topbar .fi-sidebar-header {
        background-color: var(--primary-600);
    }

    .dark .fi-body .fi-topbar,
    .dark .fi-body.fi-body-has-topbar .fi-sidebar-header {
        background-color: var(--primary-800);
    }

    .fi-topbar .fi-logo,
    .fi-sidebar-header .fi-logo,
    .fi-topbar > .fi-icon-btn,
    .fi-topbar > .fi-icon-btn:hover,
    .fi-topbar .fi-topbar-database-notifications-btn,
    .fi-topbar .fi-topbar-database-notifications-btn:hover {
        color: #fff;
    }

    /* In dark mode the search box is see-through, and gray on a color is hard to read. */
    .dark .fi-topbar .fi-input-wrp {
        background-color: var(--gray-900);
    }

    /* Not the search field: its box already gets an outline of its own, below. */
    .fi-topbar :focus-visible:not(.fi-input) {
        outline: 2px solid #fff;
        outline-offset: 2px;
    }

    /* A red outline means a mistake, so the field being typed in gets a dark or light one instead. */
    .fi-input-wrp:not(.fi-invalid):focus-within {
        --tw-ring-color: var(--gray-600);
    }

    .dark .fi-input-wrp:not(.fi-invalid):focus-within {
        --tw-ring-color: var(--gray-300);
    }
</style>
