<style>
    @page { size: A4 portrait; margin: 14mm 14mm 16mm; @bottom-right { content: "Halaman " counter(page) " dari " counter(pages); font-size: 9px; color: #333; } }
    * { box-sizing: border-box; margin: 0; padding: 0; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    body { font-family: system-ui, -apple-system, "Segoe UI", "Liberation Sans", "DejaVu Sans", sans-serif; color: #111; font-size: 11.5px; line-height: 1.45; }
    table { border-collapse: collapse; width: 100%; }
    .parties { display: flex; gap: 24px; margin-bottom: 12px; }
    .parties > div { flex: 1; }
    .label { font-size: 9.5px; text-transform: uppercase; letter-spacing: .12em; color: #333; margin-bottom: 2px; }
    .lines th { text-align: left; padding: 6px 7px; font-size: 10px; text-transform: uppercase; letter-spacing: .06em; border-top: 1.5px solid #000; border-bottom: 1px solid #000; }
    .lines td { padding: 6px 7px; border-bottom: .5px solid #000; vertical-align: top; }
    .num { text-align: right; white-space: nowrap; }
    .totals { margin: 10px 0 0 auto; width: 52%; }
    .totals td { padding: 3px 7px; }
    .totals .grand td { border-top: 2px solid #111; font-weight: 800; font-size: 13px; }
    .words { margin-top: 8px; font-style: italic; color: #333; }
    .box { margin-top: 14px; font-size: 10.5px; }
    .box h4 { font-size: 10px; text-transform: uppercase; letter-spacing: .1em; color: #333; margin-bottom: 3px; }
    .box p { white-space: pre-line; }
    .sign { display: flex; justify-content: space-between; margin-top: 26px; text-align: center; }
    .sign > div { width: 30%; }
    .sign .space { height: 64px; }
    .sign .who { border-top: 1px solid #111; padding-top: 3px; }
    .muted { color: #333; }
</style>
