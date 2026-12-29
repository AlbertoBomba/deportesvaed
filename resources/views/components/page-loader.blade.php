{{-- Inline styles: this must cover the page before app.css has been applied. --}}
<style>
    html:root {
        --livewire-progress-bar-color: #d9431f;
    }

    .page-loader {
        position: fixed;
        inset: 0;
        z-index: 200;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 1rem;
        background: #f7f7f2;
        color: #20231f;
        font: 700 0.875rem/1 ui-sans-serif, system-ui, sans-serif;
        opacity: 0;
        visibility: hidden;
        pointer-events: none;
        transition: opacity 0.2s, visibility 0.2s;
    }

    [data-page-loading] .page-loader {
        opacity: 1;
        visibility: visible;
        transition: none;
        animation: page-loader-timeout 0s 8s forwards;
    }

    [data-page-loading="navigating"] .page-loader {
        background: rgb(247 247 242 / 0.85);
        transition: opacity 0.15s 0.2s, visibility 0s 0.2s;
        animation: none;
    }

    .page-loader-spinner {
        width: 3rem;
        height: 3rem;
        border: 4px solid rgb(32 35 31 / 0.15);
        border-top-color: #d9431f;
        border-radius: 50%;
        animation: page-loader-spin 0.8s linear infinite;
    }

    @keyframes page-loader-spin {
        to { transform: rotate(360deg); }
    }

    @keyframes page-loader-timeout {
        to { opacity: 0; visibility: hidden; }
    }

    @media (prefers-reduced-motion: reduce) {
        .page-loader-spinner { animation-duration: 3s; }
    }
</style>
<noscript><style>.page-loader { display: none; }</style></noscript>
<div class="page-loader" role="status">
    <span class="page-loader-spinner" aria-hidden="true"></span>
    <span>Cargando…</span>
</div>
