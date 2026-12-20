<link rel="stylesheet" href="{{ asset('css/office.css') }}">
<style>
    .fi-page { --pn-ink:#071b46; --pn-muted:#475569; --pn-emphasis:#0047ff; --pn-line:#e2e8f0; --pn-input:#758597; --pn-tint:#edf3ff; --pn-alert:#a92020; color:var(--pn-ink); overflow-wrap:anywhere }
    .pn-stack, .pn-form { display:grid; gap:1rem; min-width:0; grid-template-columns:minmax(0, 1fr) }
    .pn-row { display:flex; align-items:center; flex-wrap:wrap; gap:.85rem; min-width:0 }
    .pn-grow { flex:1 1 12rem; min-width:0; display:grid; gap:.3rem }
    .pn-muted { color:var(--pn-muted); font-size:.9rem; line-height:1.55 }
    .pn-grid,.pn-metrics { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%,17rem),1fr)); gap:1rem }
    .pn-metrics { grid-template-columns:repeat(auto-fit,minmax(min(100%,10rem),1fr)) }
    .pn-number { font-size:2rem; font-weight:650; line-height:1.6; font-variant-numeric:tabular-nums; letter-spacing:-.03em }
    .pn-tool { display:grid; gap:.25rem; align-content:start; border:1px solid var(--pn-line); padding:1rem; border-radius:.75rem; color:var(--pn-emphasis); transition:background .15s }
    .pn-tool:hover, .pn-tool:focus-visible { background:var(--pn-tint) }
    .fi-page :is(h2,h3) { font-weight:600 }
    .pn-stack>h2 { font-size:1.15rem }
    .fi-page progress { width:100%; height:.6rem; accent-color:var(--pn-emphasis); margin-block:0 .75rem }
    .pn-field { min-width:0; display:grid; gap:.35rem; font-weight:550; font-size:.9rem; align-content:start }
    .pn-field :is(input,textarea,select) { border:1px solid var(--pn-input); border-radius:.5rem; padding:.6rem .8rem; min-width:0; width:100%; min-height:44px; font-size:1rem; font-weight:400; background:white }
    .pn-field input[type=datetime-local] { appearance:none }
    .pn-control { display:flex; align-items:center; min-height:44px; gap:.75rem; cursor:pointer }
    .pn-control input { width:1.2rem; height:1.2rem; accent-color:var(--pn-emphasis); flex-shrink:0 }
    .pn-item { padding-block:.85rem; border-bottom:1px solid var(--pn-line) }
    .pn-item:last-child { border-bottom:none }
    .pn-group { background:var(--pn-tint); padding:1rem; border-radius:.6rem }
    .pn-error { color:var(--pn-alert); font-size:.95rem }
    .fi-page summary { cursor:pointer; min-height:44px; padding-block:.5rem; font-weight:550 }
    .fi-page .fi-btn { min-height:44px }
    .fi-page :focus-visible { outline:3px solid var(--pn-emphasis); outline-offset:3px; scroll-margin-top:6rem }
    @media(prefers-reduced-motion:reduce) { .fi-page * { transition:none!important; animation:none!important } }
</style>
<script>
    // Switching accounts in the marketplace can happen on a separate origin.
    (() => {
        const expected = @js(\App\Services\Permissions::snapshot(auth()->user()));
        const root = document.documentElement;
        let generation = 0;
        function conceal() {
            generation++;
            root.style.display = 'none';
        }
        async function verify() {
            if (document.hidden) return conceal();
            const check = ++generation;
            let session;
            try {
                const response = await fetch('/api/management/session', {cache:'no-store', headers:{Accept:'application/json'}});
                if (response.ok) session = await response.json();
            } catch {
                if (check === generation) conceal();
                return;
            }
            if (check !== generation) return;
            if (session?.id !== expected.id) {
                conceal();
                window.dispatchEvent(new Event('office-session-ended'));
                location.replace(@js(config('app.frontend_url').'/home'));
            } else if (session.version !== expected.version) {
                conceal();
                window.dispatchEvent(new Event('office-session-ended'));
                location.replace('/admin');
            } else {
                root.style.removeProperty('display');
            }
        }
        window.addEventListener('pagehide', conceal);
        window.addEventListener('pageshow', verify);
        window.addEventListener('focus', verify);
        document.addEventListener('visibilitychange', verify);
        setInterval(verify, 5000);
    })();
</script>
