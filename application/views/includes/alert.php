<?php
/**
 * KYA-HI POS — shared Alpine alert partial.
 *
 * Include this ONCE inside a migrated view (after the page content or near
 * the top). It renders a dismissible toast/alert driven by the global
 * `Kyahi.alert(type, message)` helper from assets/js/kyahi.js.
 *
 * Usage:
 *   require_once 'includes/alert.php';
 *
 * Trigger from any Alpine/fetch code:
 *   Kyahi.alert('success', 'Customer saved');
 *   Kyahi.alert('error',   'Something went wrong');
 */
?>
<div
    x-data="kyahiAlert"
    x-cloak
    @kyahi-alert.window="flash($event.detail.type, $event.detail.message)"
    class="pointer-events-none fixed inset-x-0 bottom-4 z-50 flex justify-end px-4 sm:bottom-auto sm:top-32"
>
    <div
        x-show="show"
        x-transition:enter="transition ease-out duration-300"
        x-transition:enter-start="opacity-0 translate-y-2"
        x-transition:enter-end="opacity-100 translate-y-0"
        x-transition:leave="transition ease-in duration-200"
        x-transition:leave-start="opacity-100 translate-y-0"
        x-transition:leave-end="opacity-0 translate-y-2"
        role="alert"
        class="pointer-events-none w-full max-w-md rounded-lg border bg-white px-4 py-3 shadow-lg"
        :class="type === 'success'
            ? 'border-green-200 text-green-800'
            : 'border-red-200 text-red-800'"
    >
        <div class="flex items-start justify-between gap-3">
            <p class="text-sm font-medium" x-text="message"></p>
            <button
                type="button"
                @click="hide()"
                class="pointer-events-auto text-gray-400 hover:text-gray-600"
                aria-label="Close"
            >&times;</button>
        </div>
    </div>
</div>
