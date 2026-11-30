{literal}
<style>
.ff-dot { display: inline-block; width: 12px; height: 12px; border-radius: 50%; flex: 0 0 12px; }
.ff-bar { display: flex; height: 10px; border-radius: 5px; overflow: hidden; background: var(--bs-secondary-bg); }
.ff-bar > span { display: block; height: 100%; }
.ff-bar-lg { height: 14px; border-radius: 7px; }
.ff-step { display: inline-flex; align-items: center; justify-content: center; width: 26px; height: 26px; border-radius: 50%; background: var(--bs-primary); color: #fff; font-size: .85rem; margin-right: .35rem; }
.ff-type-card { cursor: pointer; transition: border-color .15s, box-shadow .15s; }
.ff-type-card:has(input:checked) { border-color: var(--bs-primary) !important; box-shadow: 0 0 0 .2rem rgba(var(--bs-primary-rgb), .15); }
.ff-split-label { width: 170px; flex: 0 0 170px; }
.ff-cond-word { width: 34px; flex: 0 0 34px; font-weight: 500; }
.ff-dev > summary, details.card > summary { cursor: pointer; list-style: none; }
.ff-dev > summary::before, details.card > summary::before { content: "\25B8"; display: inline-block; margin-right: .5rem; transition: transform .15s; }
details[open].ff-dev > summary::before, details[open].card > summary::before { transform: rotate(90deg); }
.ff-flag-card .ff-legend { display: flex; flex-wrap: wrap; gap: .25rem 1rem; font-size: .875rem; }
.ff-flag-card .ff-legend span { display: inline-flex; align-items: center; gap: .35rem; }
.ff-kpi { font-size: 1.75rem; font-weight: 600; line-height: 1.2; }
@media (max-width: 575.98px) { .ff-split-label { width: 110px; flex-basis: 110px; } }
</style>
{/literal}
