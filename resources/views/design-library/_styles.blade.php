<style>
    .dl-toolbar { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:.5rem; margin-bottom:1rem; }
    .dl-crumbs { font-size:.85rem; color:#6c757d; }
    .dl-crumbs a { color:#6c757d; }
    .dl-filters .card-header { padding:.6rem .9rem; }
    .dl-filter-title { font-size:.72rem; font-weight:700; letter-spacing:.06em; text-transform:uppercase; color:#6c757d; margin:.9rem 0 .35rem; }
    .dl-filter-title:first-child { margin-top:0; }
    .dl-check { display:flex; align-items:center; justify-content:space-between; font-size:.85rem; padding:.18rem 0; cursor:pointer; margin:0; font-weight:400; }
    .dl-check input { margin-right:.5rem; }
    .dl-check .dl-count { color:#9aa3ad; font-size:.75rem; }
    .dl-dot { display:inline-block; width:12px; height:12px; border-radius:50%; margin-right:.45rem; border:1px solid rgba(0,0,0,.15); vertical-align:-1px; }
    .dl-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(170px,1fr)); gap:14px; }
    .dl-card { background:#fff; border:1px solid #e9ecef; border-radius:12px; overflow:hidden; position:relative; display:flex; flex-direction:column; }
    .dl-card .dl-img { display:block; aspect-ratio:1/1; width:100%; background:#eef0f3; }
    .dl-card .dl-img img { width:100%; height:100%; object-fit:cover; display:block; }
    .dl-card .dl-body { padding:.55rem .7rem .7rem; }
    .dl-card .dl-code { font-weight:700; font-size:.85rem; color:#1f2d3d; display:block; }
    .dl-card .dl-sub { font-size:.75rem; color:#6c757d; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; display:block; }
    .dl-toggle { position:absolute; top:8px; right:8px; width:34px; height:34px; border-radius:50%; border:none; background:rgba(255,255,255,.94); color:#6c757d; box-shadow:0 1px 4px rgba(0,0,0,.2); display:flex; align-items:center; justify-content:center; cursor:pointer; }
    .dl-toggle:hover { color:#e0405a; }
    .dl-toggle.selected { background:#e0405a; color:#fff; }
    .dl-toggle:disabled { opacity:.6; cursor:wait; }
    .dl-toggle.dl-toggle-wide { position:static; width:100%; height:auto; border-radius:.25rem; padding:.55rem; box-shadow:none; border:1px solid #e0405a; background:#fff; color:#e0405a; font-weight:600; }
    .dl-toggle.dl-toggle-wide.selected { background:#e0405a; color:#fff; }
    .dl-tag-excl { position:absolute; top:8px; left:8px; font-size:.65rem; background:#1d3557; color:#fff; padding:2px 7px; border-radius:10px; font-weight:600; }
    .dl-chip { display:inline-block; background:#fff; border:1px solid #dfe3e8; border-radius:20px; padding:.2rem .7rem; font-size:.78rem; color:#344054; margin:0 .3rem .4rem 0; }
    .dl-chip:hover { border-color:#1d6fe0; color:#1d6fe0; text-decoration:none; }
    .dl-swatches { display:flex; align-items:center; margin-top:.3rem; }
    .dl-swatch { width:16px; height:16px; border-radius:50%; border:1px solid rgba(0,0,0,.18); margin-right:3px; display:inline-block; }
    .dl-more { font-size:.7rem; color:#6c757d; margin-left:2px; }
    .dl-avail { font-size:.68rem; font-weight:600; padding:2px 7px; border-radius:10px; display:inline-block; }
    .dl-avail.in_stock { background:#e3f6ea; color:#1a7f45; }
    .dl-avail.limited { background:#fff4d6; color:#946200; }
    .dl-avail.made_to_order { background:#e5eeff; color:#1d4fb3; }
    .dl-avail.out_of_stock { background:#fde7e7; color:#b42318; }
    .dl-detail-img { width:100%; max-height:640px; object-fit:contain; background:#eef0f3; border-radius:12px; }
    .dl-spec dt { color:#6c757d; font-weight:500; }
    .dl-colour-opt { display:inline-flex; align-items:center; border:1px solid #dfe3e8; border-radius:20px; padding:.25rem .7rem .25rem .35rem; margin:0 .4rem .5rem 0; cursor:pointer; font-size:.82rem; background:#fff; }
    .dl-colour-opt input { margin-right:.4rem; }
    .dl-colour-opt .dl-swatch { width:20px; height:20px; margin-right:.45rem; }
    .dl-sel-count { background:#e0405a; color:#fff; border-radius:10px; padding:0 .45rem; font-size:.75rem; margin-left:.25rem; }
    @media (max-width: 576px) { .dl-grid { grid-template-columns:repeat(2,1fr); gap:10px; } }
</style>
