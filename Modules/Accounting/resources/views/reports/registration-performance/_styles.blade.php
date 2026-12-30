<style>
.rp {
    --rp-surface: #fff; --rp-surface-2: #faf6fe; --rp-line: #e7dcf2; --rp-line-soft: #f0e8f8;
    --rp-ink: #241350; --rp-ink-2: #64558f; --rp-ink-3: #7d6fa3; --rp-track: #ede4f6; --rp-band: #241350;
    --rp-accent: #c01178; --rp-accent-2: #e8189e;
    --rp-green: #17804a; --rp-amber: #9a6207; --rp-red: #c62c2c;
    --rp-tod: #c96e00; --rp-pre: #c01178; --rp-kg1: #0b6e92; --rp-kg2: #4c7a0f;
    /* Title rows carry white text in both themes */
    --rp-pre-band: #c01178; --rp-kg1-band: #0b6e92; --rp-kg2-band: #4c7a0f; --rp-red-band: #c62c2c;
    max-width: 1340px; margin: 0 auto; color: var(--rp-ink); counter-reset: rp-section;
    font-variant-numeric: tabular-nums;
}
[data-bs-theme="dark"] .rp {
    --rp-surface: #1d1040; --rp-surface-2: #251551; --rp-line: #352168; --rp-line-soft: #2b1a57;
    --rp-ink: #f4efff; --rp-ink-2: #bcabe4; --rp-ink-3: #9c8dc6; --rp-track: #3a2673; --rp-band: #3b2478;
    --rp-accent: #ff4fc9; --rp-accent-2: #ff8ad9;
    --rp-green: #3dd17f; --rp-amber: #ffb13b; --rp-red: #ff7a7a;
    --rp-tod: #ffb13b; --rp-pre: #ff4fc9; --rp-kg1: #3fcbee; --rp-kg2: #8dc63f;
}
.rp h1, .rp h2, .rp h3, .rp h4 { color: var(--rp-ink); font-weight: 700; line-height: 1.25; margin: 0; }
.rp .tone-good { --c: var(--rp-green); }
.rp .tone-mid { --c: var(--rp-amber); }
.rp .tone-bad { --c: var(--rp-red); }
.rp .tone-none { --c: var(--rp-ink-3); }
.rp-tone { color: var(--c); }
.rp-lab { font-size: .75rem; font-weight: 700; color: var(--rp-ink-2); }
.rp-sub { font-size: .75rem; color: var(--rp-ink-3); }
.rp-fig { font-weight: 700; color: var(--c, var(--rp-ink)); line-height: 1.2; }
#rpResults.is-loading { opacity: .5; pointer-events: none; }

/* Title and filters */
.rp-bar { display: flex; flex-wrap: wrap; align-items: center; gap: .75rem; padding-bottom: 1rem; border-bottom: 1px solid var(--rp-line); }
.rp-brand { flex: 1 1 220px; }
.rp-brand h1 { font-size: 1.15rem; }
.rp-brand p { margin: 0; font-size: .68rem; font-weight: 600; letter-spacing: .14em; color: var(--rp-ink-3); }
.rp-meta { font-size: .8rem; color: var(--rp-ink-2); }
.rp-field { flex: 0 1 150px; min-width: 140px; }
.rp-field-wide { flex-basis: 230px; }
/* A year is always chosen */
.rp-field:not(.rp-field-wide) .select2-selection__clear { display: none; }

/* Masthead */
.rp-masthead { padding: 2.5rem 0 2rem; border-bottom: 3px solid var(--rp-ink); }
.rp-kicker { font-size: .78rem; font-weight: 700; color: var(--rp-accent); }
.rp-masthead h2 { font-size: clamp(1.75rem, 4vw, 3rem); margin: .6rem 0 .75rem; }
.rp-masthead p { max-width: 62ch; margin: 0; font-size: 1rem; color: var(--rp-ink-2); }
.rp-masthead p b { color: var(--rp-ink); }
.rp-ledger { display: flex; flex-wrap: wrap; margin-top: 1.75rem; border-top: 1px solid var(--rp-line); }
.rp-ledger > div { flex: 1 1 118px; padding: 1.1rem .9rem 1rem; border-inline-start: 1px solid var(--rp-line); }
.rp-ledger > div:first-child { border-inline-start: 0; padding-inline-start: 0; }
.rp-ledger .rp-fig { font-size: clamp(1.4rem, 2vw, 1.85rem); margin-top: .35rem; }
.rp-line { height: 6px; margin-top: .6rem; border-radius: 4px; background: var(--rp-track); overflow: hidden; }
.rp-line i { display: block; height: 100%; border-radius: 4px; background: var(--c, var(--rp-accent)); }

/* Sections */
.rp-sec { padding-top: 3rem; counter-increment: rp-section; }
.rp-head { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 1rem; padding-bottom: .75rem; margin-bottom: 1.35rem; border-bottom: 1px solid var(--rp-line); }
.rp-idx::before { content: counter(rp-section, decimal-leading-zero); font-size: .78rem; font-weight: 700; color: var(--rp-accent); }
.rp-txt { flex: 1; min-width: 200px; }
.rp-txt h3 { font-size: clamp(1.1rem, 1.9vw, 1.4rem); }
.rp-txt p { margin: .2rem 0 0; font-size: .8rem; color: var(--rp-ink-3); }
.rp-legend { display: flex; flex-wrap: wrap; gap: .9rem; font-size: .75rem; font-weight: 600; color: var(--rp-ink-2); }
.rp-legend i { display: inline-block; width: 9px; height: 9px; margin-inline-end: 6px; border-radius: 2px; background: var(--c); }

/* Stages */
.rp-cols, .rp-collabels { display: grid; grid-template-columns: repeat(4, 1fr); gap: 1.1rem; padding: 0 .4rem; }
.rp-cols { height: 230px; border-bottom: 2px solid var(--rp-line); }
.rp-cols > div { display: flex; flex-direction: column; justify-content: flex-end; align-items: center; gap: .5rem; height: 100%; }
.rp-colvalue { font-size: 1.2rem; font-weight: 700; }
.rp-col { width: 100%; max-width: 120px; border-radius: 6px 6px 0 0; transform-origin: bottom; animation: rp-rise .9s cubic-bezier(.16, 1, .3, 1); }
.rp-collabels { padding-top: .6rem; text-align: center; font-size: .82rem; font-weight: 600; }
.rp-collabels small { display: block; font-weight: 500; color: var(--rp-ink-3); }

/* Regions */
.rp-regions { display: grid; grid-template-columns: repeat(auto-fit, minmax(258px, 1fr)); gap: .9rem; }
.rp-region { padding: 1.25rem; background: var(--rp-surface); border: 1px solid var(--rp-line); border-inline-start: 4px solid var(--c); border-radius: 14px; }
.rp-region h4 { font-size: 1rem; }
.rp-region .rp-fig { margin-top: .6rem; font-size: 2rem; }
.rp-cap { font-size: .78rem; color: var(--rp-ink-2); }

/* Branches */
.rp-tiles { display: grid; grid-template-columns: repeat(auto-fill, minmax(176px, 1fr)); gap: .75rem; }
.rp-tile { display: grid; grid-template-columns: 1fr 12px; gap: .75rem; align-items: end; padding: .9rem; background: var(--rp-surface); border: 1px solid var(--rp-line); border-top: 3px solid var(--c); border-radius: 14px; }
.rp-tile > div:first-child { min-width: 0; }
.rp-tilename { font-size: .85rem; font-weight: 700; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.rp-tile .rp-fig { margin-top: .4rem; font-size: 1.75rem; color: var(--rp-ink); }
.rp-tilerate { margin-top: .4rem; font-size: .85rem; font-weight: 700; color: var(--c); }
.rp-tilecol { position: relative; height: 84px; border-radius: 6px; background: var(--rp-track); }
.rp-tilecol i { position: absolute; inset: auto 0 0; border-radius: 6px; background: var(--c); transform-origin: bottom; animation: rp-rise .9s cubic-bezier(.16, 1, .3, 1); }
.rp-tilecol span { position: absolute; left: -3px; right: -3px; height: 2px; background: var(--rp-ink); opacity: .6; }

/* Small figures and rankings */
.rp-strip { display: flex; flex-wrap: wrap; margin-bottom: .9rem; background: var(--rp-surface); border: 1px solid var(--rp-line); border-radius: 13px; overflow: hidden; }
.rp-strip > div { flex: 1 1 150px; padding: .95rem 1rem; border-inline-start: 1px solid var(--rp-line-soft); }
.rp-strip > div:first-child { border-inline-start: 0; }
.rp-strip .rp-fig { margin-top: .25rem; font-size: 1.35rem; }
.rp-ranking { margin-bottom: .9rem; background: var(--rp-surface); border: 1px solid var(--rp-line); border-radius: 14px; overflow: hidden; }
.rp-ranking > div { display: grid; grid-template-columns: 28px 1fr 1fr 110px; gap: .75rem; align-items: center; padding: .6rem 1rem; }
.rp-ranking > div + div { border-top: 1px solid var(--rp-line-soft); }
.rp-n { font-size: .75rem; color: var(--rp-ink-3); }
.rp-name { font-size: .85rem; font-weight: 600; }
.rp-track { height: 8px; border-radius: 4px; background: var(--rp-track); overflow: hidden; }
.rp-track i { display: block; height: 100%; border-radius: 4px; background: var(--c); }
.rp-value { font-size: .85rem; font-weight: 700; text-align: end; }

/* Tables */
.rp-scroll { overflow-x: auto; background: var(--rp-surface); border: 1px solid var(--rp-line); border-radius: 14px; }
.rp-scroll table { width: 100%; min-width: 680px; border-collapse: collapse; font-size: .85rem; }
.rp-scroll th { padding: .75rem .65rem; font-size: .72rem; font-weight: 700; text-align: center; white-space: nowrap; color: #fff !important; background: var(--th) !important; }
.rp-scroll td { padding: .65rem; text-align: center; border-bottom: 1px solid var(--rp-line-soft); }
.rp-scroll .tx { text-align: start; font-weight: 600; white-space: nowrap; }
.rp-scroll .note { min-width: 130px; font-size: .78rem; font-weight: 500; white-space: normal; }
.rp-scroll .sr { width: 40px; font-size: .75rem; color: var(--rp-ink-3); }
.rp-scroll .z { color: var(--rp-ink-3); opacity: .6; }
.rp-scroll tbody tr:nth-child(even) { background: var(--rp-surface-2); }
.rp-scroll tfoot td { padding: .8rem .65rem; font-weight: 700; background: var(--rp-surface-2); border-top: 2px solid var(--th); border-bottom: 0; }
.rp-pill { display: inline-block; padding: .2rem .55rem; border-radius: 6px; font-size: .75rem; font-weight: 700; white-space: nowrap; color: var(--c); background: var(--rp-surface-2); }
.rp-mini { height: 6px; min-width: 60px; border-radius: 3px; background: var(--rp-track); overflow: hidden; }
.rp-mini i { display: block; height: 100%; border-radius: 3px; background: var(--c); }
.rp-empty { padding: 5rem 1.5rem; text-align: center; color: var(--rp-ink-3); }
.rp-empty i { font-size: 3rem; }

@keyframes rp-rise { from { transform: scaleY(0); } }

@media (max-width: 620px) {
    .rp-field, .rp-field-wide { flex: 1 1 100%; }
    .rp-tiles { grid-template-columns: repeat(2, 1fr); }
    .rp-ranking > div { grid-template-columns: 22px 1fr auto; }
    .rp-track { display: none; }
}
@media (prefers-reduced-motion: reduce) {
    .rp-col, .rp-tilecol i { animation: none; }
}
@media print {
    .layout-menu, .layout-navbar, .content-footer, .theme-customizer, .rp-bar .btn, .rp-field { display: none !important; }
    .layout-page, .layout-wrapper .content-wrapper { padding: 0 !important; margin: 0 !important; }
    .rp { print-color-adjust: exact; -webkit-print-color-adjust: exact; }
    .rp-tile, .rp-region, .rp-strip, .rp-scroll tr, .rp-ranking > div { break-inside: avoid; }
    .rp-head { break-after: avoid; }
    .rp-scroll { overflow: visible; }
    .rp-scroll table { min-width: 0; font-size: .65rem; }
    .rp-scroll th { white-space: normal; font-size: .6rem; }
    .rp-scroll th, .rp-scroll td { padding: .3rem .2rem; }
}
</style>
