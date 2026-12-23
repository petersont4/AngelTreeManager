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

    /*
     * The arrow next to a heading that sorts a list sits in the space between two columns, so it
     * makes no column wider. Otherwise the last columns of a wide list would go off the screen.
     */
    .fi-ta-header-cell-sort-btn .fi-icon {
        width: 1rem;
        height: 1rem;
        margin-inline-end: -1.25rem;
    }

    /* The list of suggestions under an address box. */
    .address-input {
        position: relative;
    }

    .address-suggestions {
        position: absolute;
        z-index: 20;
        inset-inline: 0;
        overflow: hidden;
        border: 1px solid var(--gray-300);
        border-radius: .5rem;
        background-color: #fff;
        box-shadow: 0 10px 15px -3px rgb(0 0 0 / .15);
        font-size: .875rem;
    }

    .address-suggestions li {
        padding: .5rem .75rem;
        cursor: pointer;
    }

    .address-suggestions li[aria-selected="true"] {
        background-color: var(--gray-100);
    }

    .address-suggestions span,
    .address-suggestions small {
        display: block;
    }

    .address-suggestions small,
    .address-suggestions p {
        color: var(--gray-600);
        font-size: .8125rem;
    }

    .address-suggestions .address-suggestions-note {
        color: var(--warning-700);
    }

    .address-suggestions p {
        padding: .375rem .75rem;
        border-top: 1px solid var(--gray-200);
        font-size: .75rem;
    }

    .address-suggestions a {
        text-decoration: underline;
    }

    .dark .address-suggestions {
        border-color: var(--gray-700);
        background-color: var(--gray-900);
    }

    .dark .address-suggestions li[aria-selected="true"] {
        background-color: var(--gray-800);
    }

    .dark .address-suggestions small,
    .dark .address-suggestions p {
        color: var(--gray-400);
    }

    .dark .address-suggestions .address-suggestions-note {
        color: var(--warning-400);
    }

    .dark .address-suggestions p {
        border-color: var(--gray-700);
    }
</style>
