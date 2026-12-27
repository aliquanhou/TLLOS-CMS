    <style>
        :root {
            --ink: {{ $inkColor }}; --ink-soft: #55616e; --line: #e5e8ec;
            --brand: {{ $brand }}; --accent: {{ $accent }}; --brand-soft: #eef4f9;
            --bg: #ffffff; --page: {{ $floor }};
            --wrap-max: {{ $wrapMax ?? 1080 }}px;
            --archive-cols: {{ $archiveCols ?? 3 }};
            --radius: 10px;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0; background: var(--page); color: var(--ink);
            font: 16px/1.75 -apple-system, BlinkMacSystemFont, "Segoe UI", "PingFang SC",
                  "Hiragino Sans GB", "Microsoft YaHei", sans-serif;
            -webkit-font-smoothing: antialiased;
        }
        a { color: var(--brand); text-decoration: none; }
        a:hover { text-decoration: underline; }

        .site-head { background: var(--bg); border-bottom: 1px solid var(--line); }
        .site-head-inner {
            max-width: var(--wrap-max, 1080px); margin: 0 auto; padding: 0 20px;
            height: 62px; display: flex; align-items: center; gap: 26px;
        }
        .brand { font-weight: 700; font-size: 18px; letter-spacing: .02em; color: var(--brand); }
        .brand-logo { height: 26px; width: auto; display: block; }
        .brand small { font-weight: 400; font-size: 12px; color: var(--ink-soft); margin-left: 8px; }
        .nav { display: flex; gap: 20px; margin-left: auto; font-size: 14px; }
        .nav a { color: var(--ink-soft); }
        .nav a:hover, .nav a.on { color: var(--brand); text-decoration: none; }

        .wrap { max-width: var(--wrap-max, 1080px); margin: 0 auto; padding: 26px 20px 64px; }
        .crumb { font-size: 13px; color: var(--ink-soft); margin-bottom: 14px; }
        .crumb a { color: var(--ink-soft); }

        .sheet { background: var(--bg); border: 1px solid var(--line); border-radius: var(--radius); }

        /* 文章 */
        .article { padding: 34px 40px 40px; }
        .article h1 { font-size: 30px; line-height: 1.35; margin: 0 0 12px; letter-spacing: -.01em; }
        .meta { display: flex; flex-wrap: wrap; gap: 14px; font-size: 13px; color: var(--ink-soft); margin-bottom: 22px; }
        .meta .tag { background: var(--brand-soft); color: var(--brand); padding: 2px 9px; border-radius: 999px; }
        .summary-box {
            background: var(--brand-soft); border-left: 3px solid var(--brand);
            padding: 12px 16px; border-radius: 0 6px 6px 0; color: #2b3c4d; font-size: 15px; margin-bottom: 26px;
        }
        .body { font-size: 16px; }
        .body p { margin: 0 0 16px; }
        .body h2 { font-size: 21px; margin: 34px 0 14px; padding-left: 10px; border-left: 4px solid var(--brand); }
        .body h3 { font-size: 17px; margin: 26px 0 10px; }
        .body img { max-width: 100%; height: auto; border-radius: 8px; display: block; margin: 18px 0; }
        .body ul, .body ol { padding-left: 22px; }
        .body table { width: 100%; border-collapse: collapse; margin: 16px 0; font-size: 14px; }
        .body table th { background: #f2f5f8; text-align: left; padding: 9px 12px; border: 1px solid var(--line); font-weight: 600; }
        .body table td { padding: 9px 12px; border: 1px solid var(--line); }

        /* 块样式（与 BlockRenderer 输出的 class 对应） */
        .blk-figure { margin: 20px 0; }
        .blk-figure figcaption { font-size: 13px; color: var(--ink-soft); margin-top: 6px; }
        .blk-gallery { display: grid; gap: 10px; margin: 18px 0; }
        .blk-gallery.cols-2 { grid-template-columns: repeat(2, 1fr); }
        .blk-gallery.cols-3 { grid-template-columns: repeat(3, 1fr); }
        .blk-gallery.cols-4 { grid-template-columns: repeat(4, 1fr); }
        @media (max-width: 640px) { .blk-gallery.cols-3, .blk-gallery.cols-4 { grid-template-columns: repeat(2, 1fr); } }
        /* 花型原图是「1 像素 = 1 针」的极端长宽比，必须给固定格位 + contain，否则撑破版式 */
        .body .blk-gallery figure {
            aspect-ratio: 1 / 1; display: flex; align-items: center; justify-content: center;
            background: #fafbfc; border: 1px solid var(--line); border-radius: 8px; overflow: hidden; padding: 8px;
        }
        .body .blk-gallery img { width: 100% !important; height: 100% !important; object-fit: cover !important; border-radius: 4px; }
        .body .blk-image img { max-height: 520px !important; width: auto !important; max-width: 100%; margin: 0 auto; object-fit: contain; }
        .body .blk-image img, .body .blk-gallery img { cursor: zoom-in; }
        .blk-table-title { font-weight: 600; margin: 24px 0 8px; }
        .download-card {
            display: flex; align-items: center; gap: 14px; flex-wrap: wrap;
            border: 1px solid var(--line); border-left: 3px solid var(--accent);
            background: #fbfcfd; border-radius: 10px; padding: 16px 18px; margin: 22px 0;
        }
        .download-card .dc-title { font-weight: 600; }
        .download-card .dc-desc { font-size: 13px; color: var(--ink-soft); flex: 1 1 240px; }
        .btn {
            display: inline-block; background: var(--brand); color: #fff; padding: 9px 18px;
            border-radius: 8px; font-size: 14px; font-weight: 600;
        }
        .btn:hover { text-decoration: none; opacity: .9; }

        /* 归档 */
        .archive-head { padding: 24px 28px; border-bottom: 1px solid var(--line); }
        .archive-head h1 { margin: 0 0 6px; font-size: 24px; }
        .archive-head .sub { font-size: 13px; color: var(--ink-soft); }
        .cards { display: grid; grid-template-columns: repeat(var(--archive-cols, 3), minmax(0, 1fr)); gap: 16px; padding: 22px 28px 28px; }
        .card { border: 1px solid var(--line); border-radius: 10px; padding: 18px 18px 16px; background: #fff; display: flex; flex-direction: column; transition: border-color .15s, box-shadow .15s; }
        .card:hover { border-color: var(--accent); box-shadow: 0 2px 10px rgba(16, 24, 40, .06); }
        .card .thumb { margin: -18px -18px 14px; border-bottom: 1px solid var(--line); border-radius: 10px 10px 0 0; overflow: hidden; background: #fafbfc; aspect-ratio: 4 / 3; }
        .card .thumb img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .card h2 { font-size: 17px; margin: 0 0 8px; line-height: 1.45; }
        .card p { margin: 0 0 12px; font-size: 13.5px; color: var(--ink-soft); flex: 1; }
        .card .foot { font-size: 12px; color: #98a2ad; display: flex; justify-content: space-between; }
        .empty { padding: 48px 28px; text-align: center; color: var(--ink-soft); }
        .pager { display: flex; gap: 8px; justify-content: center; flex-wrap: wrap; padding: 4px 28px 30px; }
        .pager a, .pager span {
            min-width: 36px; text-align: center; padding: 7px 11px; border: 1px solid var(--line);
            border-radius: 8px; font-size: 14px; background: #fff; color: var(--ink-soft);
        }
        .pager .gap { border: 0; background: transparent; min-width: 20px; padding: 7px 0; }
        .pager .cur { background: var(--brand); color: #fff; border-color: var(--brand); }

        /* 文章底部 */
        .article-foot { border-top: 1px solid var(--line); margin-top: 34px; padding-top: 18px; display: flex; justify-content: space-between; gap: 16px; flex-wrap: wrap; font-size: 14px; }
        .related { margin-top: 22px; }
        .related h3 { font-size: 16px; margin: 0 0 10px; }
        .related ul { list-style: none; padding: 0; margin: 0; }
        .related li { padding: 9px 0; border-bottom: 1px dashed var(--line); font-size: 14px; }
        .related li:last-child { border-bottom: 0; }

        /* 评论 */
        .comments { margin-top: 18px; padding: 26px 34px 30px; }
        .comments h3 { margin: 0 0 16px; font-size: 17px; }
        .comments h3 .cnt { color: var(--ink-soft); font-weight: 400; font-size: 14px; }
        .clist { list-style: none; margin: 0 0 20px; padding: 0; }
        .clist li { padding: 14px 0; border-bottom: 1px dashed var(--line); }
        .clist li:last-child { border-bottom: 0; }
        .cmeta { font-size: 13px; color: var(--ink-soft); margin-bottom: 6px; }
        .cmeta b { color: var(--ink); font-weight: 600; margin-right: 8px; }
        .ctext { font-size: 15px; line-height: 1.7; white-space: pre-wrap; word-break: break-word; }
        .creply { margin-top: 8px; padding: 9px 12px; background: var(--brand-soft); border-radius: 6px; font-size: 14px; }
        .creply b { color: var(--brand); }
        .cempty { color: var(--ink-soft); font-size: 14px; margin: 0 0 16px; }
        .cform textarea {
            width: 100%; min-height: 92px; padding: 11px 13px; border: 1px solid var(--line);
            border-radius: 8px; font: inherit; font-size: 15px; resize: vertical; outline: none;
        }
        .cform textarea:focus { border-color: var(--brand); }
        .cfoot { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-top: 10px; }
        .cfoot .msg { font-size: 13px; color: #c8102e; }
        .cfoot .msg.ok { color: #1a7f37; }
        .cneed { font-size: 14px; color: var(--ink-soft); padding: 14px 16px; background: var(--brand-soft); border-radius: 8px; }

        /* 归档类型切换 */
        .tabs { display: flex; gap: 8px; flex-wrap: wrap; margin-top: 12px; }
        .tabs a { font-size: 13px; padding: 5px 13px; border: 1px solid var(--line); border-radius: 999px; color: var(--ink-soft); background: #fff; }
        .tabs a.on { background: var(--brand); border-color: var(--brand); color: #fff; }
        .tabs a:hover { text-decoration: none; border-color: var(--brand); }
        .searchbar { display: flex; gap: 8px; margin-top: 12px; }
        .searchbar input { flex: 1; min-width: 0; padding: 8px 12px; border: 1px solid var(--line); border-radius: 8px; font: inherit; font-size: 14px; outline: none; }
        .searchbar input:focus { border-color: var(--brand); }
        .searchbar button { padding: 8px 16px; border: 0; border-radius: 8px; background: var(--brand); color: #fff; font: inherit; font-size: 14px; cursor: pointer; }

        /* 参数筛选条：每档后面跟真实款数，0 款的档位灰掉不可点 */
        .facets { margin-top: 14px; padding-top: 12px; border-top: 1px dashed var(--line); display: grid; gap: 8px; }
        .facet { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
        .facet__label { font-size: 12px; color: var(--ink-mute, #8a8f98); min-width: 62px; }
        .chip { display: inline-flex; align-items: center; gap: 4px; font-size: 12.5px; padding: 3px 10px; border: 1px solid var(--line); border-radius: 999px; background: #fff; color: var(--ink-soft); line-height: 1.7; }
        .chip i { font-style: normal; font-size: 11px; color: #9aa0a6; }
        .chip.on { background: var(--brand); border-color: var(--brand); color: #fff; }
        .chip.on i { color: rgba(255, 255, 255, .8); }
        .chip:hover { text-decoration: none; border-color: var(--brand); }
        .chip.is-off { opacity: .45; cursor: not-allowed; }
        .chip--clear { border-style: dashed; color: var(--brand); }
        .facet--reset { margin-top: 2px; }

        /* 商品瀑布流：卡片比例取花型真实画幅（--ar），列高天然错落 */
        .mason { column-count: 4; column-gap: 16px; padding: 22px 28px 10px; }
        .mason > * {
            display: block; width: 100%; margin: 0 0 16px;
            break-inside: avoid; -webkit-column-break-inside: avoid; page-break-inside: avoid;
        }
        .pcard {
            background: #fff; border: 1px solid var(--line); border-radius: 10px;
            overflow: hidden; color: inherit; text-decoration: none;
            transition: border-color .15s, box-shadow .15s, transform .15s;
        }
        .pcard:hover { border-color: var(--accent); box-shadow: 0 3px 12px rgba(16,24,40,.08); transform: translateY(-2px); text-decoration: none; }
        .pcard__pic { position: relative; width: 100%; aspect-ratio: var(--ar, 1); background: #fff; overflow: hidden; }
        .pcard__pic img { display: block; width: 100%; height: 100%; object-fit: cover; }
        .pcard__no {
            position: absolute; left: 8px; top: 8px;
            font-size: 11px; font-weight: 700; color: var(--ink);
            background: rgba(255,255,255,.94); border: 1px solid var(--line);
            border-radius: 6px; padding: 2px 7px;
        }
        .pcard__body { padding: 10px 12px 12px; }
        .pcard__name { font-size: 13.5px; font-weight: 600; line-height: 1.4; }
        .pcard__meta {
            display: flex; align-items: baseline; justify-content: space-between; gap: 8px;
            margin-top: 5px; font-size: 11.5px; color: var(--ink-soft);
        }
        .pcard__price { color: var(--brand); font-size: 14px; }
        @media (max-width: 1100px) { .mason { column-count: 3; } }
        @media (max-width: 760px) {
            .mason { column-count: 2; column-gap: 12px; padding: 16px; }
            .mason > * { margin-bottom: 12px; }
        }

        .site-foot { max-width: var(--wrap-max, 1080px); margin: 0 auto; padding: 0 20px 34px; font-size: 12.5px; color: #98a2ad; }
        .tpl-badge { display: inline-block; font-size: 11px; color: #98a2ad; border: 1px dashed var(--line); border-radius: 6px; padding: 1px 8px; }

        /* ---- 两栏：主内容 + 侧栏（侧栏没有小工具时自动退回单栏，不留空位） ---- */
        .wrap--aside {
            display: grid;
            grid-template-columns: minmax(0, 1fr) 300px;
            gap: 22px;
            align-items: start;
        }
        .wrap--aside > .main { min-width: 0; }
        .side { position: sticky; top: 18px; }
        @media (max-width: 980px) {
            .wrap--aside { grid-template-columns: 1fr; }
            .side { position: static; }
        }

        /* ---- 小工具通用样式 ---- */
        .warea { display: flex; flex-direction: column; gap: 14px; }
        .witem {
            background: #fff; border: 1px solid var(--line); border-radius: 10px;
            padding: 16px 16px 15px;
        }
        .wtitle {
            font-size: 13px; font-weight: 700; letter-spacing: .3px; margin: 0 0 10px;
            padding-left: 9px; border-left: 3px solid var(--brand); line-height: 1.2;
        }
        .wtext, .whtml { font-size: 12.8px; color: #4a5563; line-height: 1.85; }
        .whtml img { max-width: 100%; height: auto; }
        .wlinks, .wrecent, .wcats { list-style: none; margin: 0; padding: 0; }
        .wlinks li { padding: 6px 0; border-bottom: 1px dashed var(--line); }
        .wlinks li:last-child { border-bottom: 0; padding-bottom: 0; }
        .wlinks a, .wrecent a, .wcats a { font-size: 13px; color: #2b3a4a; text-decoration: none; }
        .wlinks a:hover, .wrecent a:hover, .wcats a:hover { color: var(--brand); }
        .wlinks span { display: block; font-size: 11.5px; color: var(--ink-soft); margin-top: 2px; }
        .wrecent li { display: flex; flex-direction: column; gap: 1px; padding: 6px 0; }
        .wrecent li + li { border-top: 1px dashed var(--line); }
        .wrecent a { line-height: 1.5; }
        .wrecent em { font-style: normal; font-size: 11px; color: var(--ink-soft); }
        .wcats li { display: flex; align-items: center; justify-content: space-between; padding: 6px 0; }
        .wcats li + li { border-top: 1px dashed var(--line); }
        .wcats b { font-size: 11px; font-weight: 600; color: var(--ink-soft); background: #f4f6f8; border-radius: 10px; padding: 1px 7px; }
        .wsearch { display: flex; gap: 8px; }
        .wsearch input {
            flex: 1; min-width: 0; height: 34px; padding: 0 10px; font-size: 13px;
            border: 1px solid var(--line); border-radius: 7px; background: #fbfcfd; color: var(--ink);
        }
        .wsearch button {
            height: 34px; padding: 0 14px; border: 0; border-radius: 7px; cursor: pointer;
            background: var(--brand); color: #fff; font-size: 13px;
        }

        /* ---- 自定义字段参数表（前台） ---- */
        .post-fields { margin-top: 18px; }
        .post-fields h3 { margin: 0 0 12px; font-size: 15px; color: var(--ink, #1a1a1a); }
        .field-list {
            margin: 0; display: grid; gap: 0 24px;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
        }
        .field-row {
            display: flex; align-items: baseline; gap: 8px; justify-content: space-between;
            padding: 7px 0; border-bottom: 1px dashed var(--line);
        }
        .field-row dt { color: var(--muted, #8a8a8a); font-size: 13px; }
        .field-row dd { margin: 0; font-size: 14px; font-weight: 600; }
        .field-row dd em { font-style: normal; font-weight: 400; font-size: 12px; color: var(--muted, #8a8a8a); margin-left: 3px; }

        /* ---- 首页：hero + 分区 ---- */
        .hero {
            background:
                radial-gradient(1200px 320px at 50% -140px, rgba(255,255,255,.20), transparent 70%),
                linear-gradient(160deg, var(--brand) 0%, #14324a 100%);
            color: #fff; padding: 54px 20px 46px; text-align: center;
        }
        .hero__inner { max-width: 1080px; margin: 0 auto; }
        .hero__kicker {
            font-size: 11.5px; letter-spacing: .22em; text-transform: uppercase;
            color: rgba(255,255,255,.62); margin-bottom: 14px;
        }
        .hero h1 { margin: 0 0 10px; font-size: 40px; line-height: 1.2; letter-spacing: -.01em; }
        .hero__slogan { margin: 0 auto 24px; font-size: 15.5px; color: rgba(255,255,255,.82); max-width: 620px; }
        .hero__actions { display: flex; gap: 12px; justify-content: center; flex-wrap: wrap; }
        .btn--lg { padding: 12px 26px; font-size: 15px; }
        .btn--ghost {
            background: transparent; color: #fff; border: 1px solid rgba(255,255,255,.5);
        }
        .btn--ghost:hover { background: rgba(255,255,255,.12); text-decoration: none; }
        .hero__stats {
            display: flex; gap: 42px; justify-content: center; margin-top: 34px; flex-wrap: wrap;
        }
        .hero__stats div { display: flex; flex-direction: column; align-items: center; gap: 4px; }
        .hero__stats b { font-size: 26px; font-weight: 700; letter-spacing: -.02em; }
        .hero__stats span { font-size: 12.5px; color: rgba(255,255,255,.62); }

        .home-sec { margin-top: 26px; }
        .home-sec:first-child { margin-top: 0; }
        .home-sec__head {
            display: flex; align-items: baseline; justify-content: space-between;
            gap: 16px; margin-bottom: 14px;
        }
        .home-sec__head h2 { font-size: 19px; margin: 0; letter-spacing: -.01em; }
        .home-sec__head h2 small {
            font-size: 11px; font-weight: 500; color: var(--brand);
            background: var(--brand-soft); border-radius: 999px; padding: 2px 8px; margin-left: 8px;
            vertical-align: 2px;
        }
        .home-sec__head a { font-size: 13px; color: var(--ink-soft); }
        .cards--home { padding: 0; }
        .catgrid {
            display: grid; grid-template-columns: repeat(auto-fill, minmax(180px, 1fr)); gap: 12px;
        }
        .catcard {
            display: flex; align-items: center; justify-content: space-between; gap: 10px;
            background: #fff; border: 1px solid var(--line); border-radius: 10px;
            padding: 14px 16px; color: var(--ink); text-decoration: none;
            transition: border-color .15s, box-shadow .15s;
        }
        .catcard:hover { border-color: var(--accent); box-shadow: 0 2px 10px rgba(16,24,40,.06); text-decoration: none; }
        .catcard b { font-size: 14px; font-weight: 600; }
        .catcard span { font-size: 12px; color: var(--ink-soft); }

        /* ---- 商城停用时的说明页 ---- */
        .closed { padding: 64px 28px 68px; text-align: center; }
        .closed__icon { font-size: 34px; color: var(--brand); opacity: .5; margin-bottom: 8px; }
        .closed h1 { font-size: 24px; margin: 0 0 12px; }
        .closed p { color: var(--ink-soft); font-size: 14.5px; margin: 0 auto 22px; max-width: 520px; }
        .closed__actions { display: flex; gap: 12px; justify-content: center; flex-wrap: wrap; margin-bottom: 20px; }
        .closed__hint { font-size: 12.5px !important; color: #98a2ad !important; margin-bottom: 0 !important; }

        /* ---- 页脚三栏 ---- */        .foot-cols {
            max-width: 1080px; margin: 0 auto 26px; padding: 26px 20px 0;
            border-top: 1px solid var(--line);
            display: grid; gap: 22px;
        }
        .foot-cols--1 { grid-template-columns: 1fr; max-width: 520px; margin-left: 0; }
        .foot-cols--2 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .foot-cols--3 { grid-template-columns: repeat(3, minmax(0, 1fr)); }
        .foot-cols .witem { border: 0; padding: 0; background: transparent; }
        @media (max-width: 760px) {
            .foot-cols--2, .foot-cols--3 { grid-template-columns: 1fr; }
        }

        @media (max-width: 720px) {
            .article { padding: 22px 18px 26px; }
            .article h1 { font-size: 23px; }
            .site-head-inner { height: auto; padding: 12px 16px; flex-wrap: wrap; gap: 12px; }
            .nav { margin-left: 0; width: 100%; }
            .cards { grid-template-columns: 1fr; padding: 16px; }
            .archive-head { padding: 18px; }
            .comments { padding: 20px 18px 24px; }
        }
    /* ---- 预览条（草稿/私有内容的只读预览） ---- */
    .pv-bar {
        max-width: 1080px; margin: 16px auto 0; padding: 9px 14px;
        background: #fef3c7; border: 1px solid #fcd34d; border-radius: 8px;
        color: #78350f; font-size: 13px;
    }

    /* ---- 搜索结果高亮 ---- */
    mark { background: #fde68a; color: inherit; padding: 0 1px; border-radius: 2px; }
    </style>
