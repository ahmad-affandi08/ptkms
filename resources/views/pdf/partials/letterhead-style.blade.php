<style>
    /* Kop dokumen hitam putih; empat tata letak dipilih di Perusahaan › Pengaturan (pdf_template). */
    .lh { color: #000; font-family: system-ui, -apple-system, "Segoe UI", "Liberation Sans", "DejaVu Sans", sans-serif; }
    .lh img { filter: grayscale(1) contrast(1.5) brightness(.8); }
    .lh .name { font-size: 15px; font-weight: 800; }
    .lh .addr { font-size: 10px; color: #333; white-space: pre-line; }
    .lh .ttl { font-weight: 800; letter-spacing: .1em; text-transform: uppercase; }
    .lh .meta td { padding: 1px 0 1px 10px; font-size: 11px; }
    .lh .meta td:first-child { color: #333; }
    .lh table { border-collapse: collapse; }
    .lh .lbl { font-size: 9px; text-transform: uppercase; letter-spacing: .12em; color: #333; }
    /* A. Klasik */
    .lh-klasik { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #000; padding-bottom: 10px; margin-bottom: 14px; }
    .lh-klasik .brand { display: flex; gap: 12px; align-items: center; }
    .lh-klasik .brand img { height: 52px; }
    .lh-klasik .ttl { font-size: 20px; text-align: right; }
    .lh-klasik .meta { margin-left: auto; }
    /* B. Surat resmi */
    .lh-resmi { text-align: center; margin-bottom: 14px; }
    .lh-resmi .brand { border-bottom: 4px double #000; padding-bottom: 8px; }
    .lh-resmi .brand img { height: 46px; vertical-align: middle; margin-right: 10px; }
    .lh-resmi .name { display: inline-block; vertical-align: middle; font-size: 16px; letter-spacing: .04em; text-transform: uppercase; }
    .lh-resmi .addr { margin-top: 3px; }
    .lh-resmi .ttl { font-size: 17px; margin-top: 12px; text-decoration: underline; letter-spacing: .14em; }
    .lh-resmi .no { margin-top: 2px; font-size: 11px; }
    .lh-resmi .meta { margin: 6px auto 0; font-size: 11px; }
    /* C. Formulir berbingkai */
    .lh-berbingkai { border: 1.5px solid #000; margin-bottom: 14px; }
    .lh-berbingkai > table { width: 100%; }
    .lh-berbingkai .l { padding: 8px 10px; border-right: 1.5px solid #000; width: 62%; }
    .lh-berbingkai .brand { display: flex; gap: 10px; align-items: center; }
    .lh-berbingkai .brand img { height: 46px; }
    .lh-berbingkai .r { padding: 0; vertical-align: top; }
    .lh-berbingkai .ttl { background: #000; color: #fff; text-align: center; padding: 5px; font-size: 13px; letter-spacing: .14em; }
    .lh-berbingkai .meta { width: 100%; }
    .lh-berbingkai .meta td { padding: 3px 8px; border-bottom: .5px solid #000; font-size: 10.5px; }
    .lh-berbingkai .meta tr:last-child td { border-bottom: 0; }
    .lh-berbingkai .meta td:first-child { width: 42%; }
    /* D. Minimal */
    .lh-minimal { margin-bottom: 14px; }
    .lh-minimal .bar { display: flex; justify-content: space-between; align-items: center; border-bottom: .5px solid #000; padding-bottom: 6px; font-size: 10px; }
    .lh-minimal .bar img { height: 26px; margin-right: 8px; vertical-align: middle; }
    .lh-minimal .bar .name { font-size: 11px; display: inline; vertical-align: middle; }
    .lh-minimal .row { display: flex; justify-content: space-between; align-items: flex-end; margin-top: 12px; padding-bottom: 6px; border-bottom: 2px solid #000; }
    .lh-minimal .ttl { font-size: 24px; letter-spacing: 0; text-transform: none; }
    .lh-minimal .cells { display: flex; gap: 22px; font-size: 11px; }
</style>
