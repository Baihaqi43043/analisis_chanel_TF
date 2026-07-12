<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('memory_limit', '128M');

$cfg = require __DIR__ . '/config.php';

// ── Parse OHLCV ───────────────────────────────────────────────────────────────
$csvFile    = __DIR__ . '/' . $cfg['OHLCV_FILE'];
$candleData = [];
$volumeData = [];
$errors     = [];

if (!file_exists($csvFile)) {
    $errors[] = "File tidak ditemukan: $csvFile";
} else {
    $h = fopen($csvFile, 'r');
    while (($line = fgets($h)) !== false) {
        $p = explode("\t", trim($line));
        if (count($p) < 5) continue;
        if (substr($p[0], 0, 4) < $cfg['FILTER_FROM_YEAR']) continue;
        $ts = strtotime($p[0]);
        if (!$ts) continue;
        $o = (float)$p[1]; $hi = (float)$p[2];
        $lo = (float)$p[3]; $c  = (float)$p[4];
        $v  = isset($p[5]) ? (float)$p[5] : 0;
        $candleData[] = ['time'=>$ts,'open'=>$o,'high'=>$hi,'low'=>$lo,'close'=>$c];
        $volumeData[] = ['time'=>$ts,'value'=>$v,
            'color'=>$c>=$o?'rgba(8,153,129,0.3)':'rgba(242,54,69,0.3)'];
    }
    fclose($h);
}

$totalBars  = count($candleData);
$lastCandle = $totalBars > 0 ? $candleData[$totalBars - 1] : null;

// ── Parse Trade file ──────────────────────────────────────────────────────────
$tradeFile   = __DIR__ . '/' . $cfg['TRADE_FILE'];
$trades      = [];
$pairRaw     = strtoupper(trim($cfg['TRADE_PAIR']));
$filterPairs = ($pairRaw === 'ALL') ? [] : array_map('trim', explode(',', $pairRaw));

if (file_exists($tradeFile)) {
    $h = fopen($tradeFile, 'r');
    $isHeader = true;
    while (($line = fgets($h)) !== false) {
        if ($isHeader) { $isHeader = false; continue; }
        $p = str_getcsv(trim($line));
        if (count($p) < 14) continue;
        if (!is_numeric(trim($p[0]))) continue; // skip summary/empty rows

        // Filter pair
        $simbol = strtoupper(trim($p[4]));
        if (!empty($filterPairs) && !in_array($simbol, $filterPairs)) continue;

        $tipe  = strtoupper(trim($p[5]));
        $entry = (float)$p[6];
        $sl    = (float)$p[7];
        $tp    = (float)$p[8];

        // Determine direction (handle "2" as unknown tipe)
        if (strpos($tipe, 'SELL') !== false)    $dir = 'SELL';
        elseif (strpos($tipe, 'BUY') !== false) $dir = 'BUY';
        else $dir = ($sl > $entry) ? 'SELL' : 'BUY'; // fallback: "2"

        // Clean status
        $raw = trim($p[13]);
        if (strpos($raw, 'WIN') !== false)           $status = 'WIN';
        elseif (strpos($raw, 'LOSS') !== false)      $status = 'LOSS';
        elseif (strpos($raw, 'CANCELLED') !== false) $status = 'CANCELLED';
        else                                          $status = 'BREAKEVEN';

        $ts = strtotime(trim($p[2]));
        if (!$ts) continue;

        // Floor to hour to match 1H candle timestamp
        $hourTs = (int)($ts / 3600) * 3600;

        $trades[] = [
            'no'        => (int)trim($p[0]),
            'time'      => $hourTs,
            'direction' => $dir,
            'entry'     => $entry,
            'sl'        => $sl,
            'tp'        => $tp,
            'status'    => $status,
            'pnl'       => trim($p[14]),
            'rr'        => trim($p[10]),
            'tipe'      => $tipe,
            'simbol'    => $simbol,
            'closeTime' => trim($p[3]),
        ];
    }
    fclose($h);
    usort($trades, function($a, $b) { return $a['time'] - $b['time']; });
}

function fmt($n, $d=3) { return number_format($n, $d, '.', ''); }

$candleJson = json_encode($candleData);
$volumeJson = json_encode($volumeData);
$tradeJson  = json_encode($trades);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>XAUUSD Chart 2025–2026</title>
    <script src="https://unpkg.com/lightweight-charts@4.2.0/dist/lightweight-charts.standalone.production.js"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg: #131722; --panel: #1e222d;
            --text: #d1d4dc; --accent: #2962ff; --border: #363c4e;
        }
        * { box-sizing: border-box; }
        body { margin:0; padding:0; background:var(--bg); color:var(--text);
               font-family:'Inter',sans-serif; overflow:hidden;
               display:flex; flex-direction:column; height:100vh; }
        header { height:50px; background:var(--panel); border-bottom:1px solid var(--border);
                 display:flex; align-items:center; padding:0 20px; justify-content:space-between; }
        .logo  { display:flex; align-items:center; gap:10px; }
        .badge { background:var(--accent); color:#fff; padding:4px 8px;
                 border-radius:4px; font-weight:600; font-size:14px; }
        .title { font-size:17px; font-weight:600; }
        #file-info { font-size:12px; color:#848e9c; }
        main   { flex:1; position:relative; }
        #chart-container { width:100%; height:100%; }

        /* OHLC stats panel */
        .stats { position:absolute; top:12px; left:12px;
                 background:rgba(30,34,45,0.85); backdrop-filter:blur(8px);
                 padding:12px 15px; border-radius:8px; border:1px solid var(--border);
                 z-index:10; pointer-events:none; min-width:180px; }
        .stat-row { display:flex; justify-content:space-between; gap:20px;
                    font-size:12px; margin-bottom:4px; }
        .sl  { color:#848e9c; }
        .sv  { font-weight:600; }
        .up  { color:#089981; } .down { color:#f23645; }

        /* Trade info panel */
        #trade-panel {
            display:none; position:absolute; top:12px; right:12px;
            background:rgba(20,24,35,0.95); backdrop-filter:blur(10px);
            border:1px solid var(--border); border-radius:8px;
            padding:12px 15px; z-index:20; min-width:220px; max-width:260px;
            font-size:12px; pointer-events:none;
        }
        #trade-panel h4 { margin:0 0 8px; font-size:13px; color:var(--accent); }
        .trade-row { display:flex; justify-content:space-between; margin-bottom:4px; }
        .trade-row .tk { color:#848e9c; }
        .trade-row .tv { font-weight:600; }
        .sep { border:none; border-top:1px solid var(--border); margin:6px 0; }
        .badge-win  { color:#089981; font-weight:700; }
        .badge-loss { color:#f23645; font-weight:700; }
        .badge-cancelled { color:#848e9c; font-weight:700; }
        .badge-breakeven { color:#f7a600; font-weight:700; }

        footer { height:28px; background:var(--panel); border-top:1px solid var(--border);
                 display:flex; align-items:center; padding:0 20px;
                 font-size:11px; color:#848e9c; justify-content:space-between; }
    </style>
</head>
<body>
<header>
    <div class="logo">
        <div class="badge">XAUUSD</div>
        <div class="title"><?= htmlspecialchars($cfg['SYMBOL']) ?> &bull; <?= htmlspecialchars($cfg['TIMEFRAME']) ?> &bull; <?= $cfg['FILTER_FROM_YEAR'] ?>+</div>
    </div>
    <span id="file-info">
        <?php if ($totalBars>0): ?>
            <?= number_format($totalBars) ?> bars &bull; <?= count($trades) ?> trades loaded
        <?php else: ?>
            Error: file tidak ditemukan
        <?php endif; ?>
    </span>
</header>

<main>
    <?php if (!empty($errors)): ?>
    <div style="background:#3a1a1a;border:1px solid #f23645;color:#f23645;padding:15px;margin:20px;border-radius:6px;">
        <?= implode('<br>', array_map('htmlspecialchars', $errors)) ?>
    </div>
    <?php endif; ?>

    <!-- OHLC stats -->
    <div class="stats">
        <div class="stat-row"><span class="sl">Open</span> <span id="st-o" class="sv"><?= $lastCandle ? fmt($lastCandle['open']) : '-' ?></span></div>
        <div class="stat-row"><span class="sl">High</span> <span id="st-h" class="sv"><?= $lastCandle ? fmt($lastCandle['high']) : '-' ?></span></div>
        <div class="stat-row"><span class="sl">Low</span>  <span id="st-l" class="sv"><?= $lastCandle ? fmt($lastCandle['low'])  : '-' ?></span></div>
        <div class="stat-row"><span class="sl">Close</span><span id="st-c" class="sv"><?= $lastCandle ? fmt($lastCandle['close']) : '-' ?></span></div>
        <div class="stat-row"><span class="sl">Change</span>
            <?php
                $diff=$lastCandle?$lastCandle['close']-$lastCandle['open']:0;
                $pct=$lastCandle?($diff/$lastCandle['open'])*100:0;
                $cls=$diff>=0?'up':'down';
                $sign=$diff>=0?'+':'';
            ?>
            <span id="st-d" class="sv <?= $cls ?>"><?= $lastCandle?"{$sign}".fmt($diff).' ('.fmt($pct,2).'%)':'-' ?></span>
        </div>
    </div>

    <!-- Trade info panel -->
    <div id="trade-panel">
        <h4 id="tp-title">Trade Info</h4>
        <div id="tp-body"></div>
    </div>

    <div id="chart-container"></div>
</main>

<footer>
    <span><?= htmlspecialchars($cfg['OHLCV_FILE']) ?> &bull; <?= $cfg['FILTER_FROM_YEAR'] ?>+ &bull; <?= $totalBars ?> bars</span>
    <span>&#9650; BUY &nbsp; &#9660; SELL &nbsp; Hover marker = detail</span>
</footer>

<script>
(function () {
    const candleData = <?= $candleJson ?>;
    const volumeData = <?= $volumeJson ?>;
    const trades     = <?= $tradeJson ?>;

    if (!candleData.length) {
        document.getElementById('chart-container').innerHTML =
            '<div style="color:#f23645;padding:40px;">Tidak ada data.</div>';
        return;
    }

    // ── Chart setup ──────────────────────────────────────────────────────────
    const container = document.getElementById('chart-container');
    const chart = LightweightCharts.createChart(container, {
        layout: { background: { color: '#131722' }, textColor: '#d1d4dc' },
        grid:   { vertLines:{color:'rgba(42,46,57,0.5)'}, horzLines:{color:'rgba(42,46,57,0.5)'} },
        crosshair: { mode: LightweightCharts.CrosshairMode.Normal },
        rightPriceScale: { borderColor: 'rgba(197,203,206,0.8)' },
        timeScale: { borderColor:'rgba(197,203,206,0.8)', timeVisible:true, secondsVisible:false },
    });

    const candleSeries = chart.addCandlestickSeries({
        upColor:'#089981', downColor:'#f23645',
        borderVisible:false, wickUpColor:'#089981', wickDownColor:'#f23645',
    });
    const volumeSeries = chart.addHistogramSeries({
        color:'#26a69a', priceFormat:{type:'volume'}, priceScaleId:'',
    });
    volumeSeries.priceScale().applyOptions({ scaleMargins:{top:0.8,bottom:0} });

    candleSeries.setData(candleData);
    volumeSeries.setData(volumeData);
    chart.timeScale().fitContent();

    window.addEventListener('resize', () =>
        chart.applyOptions({ width:container.clientWidth, height:container.clientHeight })
    );

    // ── Trade markers ─────────────────────────────────────────────────────────
    const colorMap = { WIN:'#089981', LOSS:'#f23645', CANCELLED:'#848e9c', BREAKEVEN:'#f7a600' };

    const markers = trades.map(t => ({
        time:     t.time,
        position: t.direction === 'BUY' ? 'belowBar' : 'aboveBar',
        color:    colorMap[t.status] || '#848e9c',
        shape:    t.direction === 'BUY' ? 'arrowUp' : 'arrowDown',
        text:     '#' + t.no,
        size:     1,
    }));
    candleSeries.setMarkers(markers);

    // ── Trade lookup by candle timestamp ──────────────────────────────────────
    const tradeByTime = {};
    trades.forEach(t => {
        if (!tradeByTime[t.time]) tradeByTime[t.time] = [];
        tradeByTime[t.time].push(t);
    });

    // ── Price lines (Entry / SL / TP) ─────────────────────────────────────────
    let activeLines = [];
    function clearLines() {
        activeLines.forEach(l => candleSeries.removePriceLine(l));
        activeLines = [];
    }
    function drawLines(t) {
        clearLines();
        activeLines.push(candleSeries.createPriceLine({
            price: t.entry, color:'#f7a600', lineWidth:1,
            lineStyle: LightweightCharts.LineStyle.Dashed,
            axisLabelVisible:true, title:'Entry',
        }));
        activeLines.push(candleSeries.createPriceLine({
            price: t.sl, color:'#f23645', lineWidth:1,
            lineStyle: LightweightCharts.LineStyle.Dashed,
            axisLabelVisible:true, title:'SL',
        }));
        activeLines.push(candleSeries.createPriceLine({
            price: t.tp, color:'#089981', lineWidth:1,
            lineStyle: LightweightCharts.LineStyle.Dashed,
            axisLabelVisible:true, title:'TP',
        }));
    }

    // ── Trade info panel ──────────────────────────────────────────────────────
    const panel  = document.getElementById('trade-panel');
    const ptitle = document.getElementById('tp-title');
    const pbody  = document.getElementById('tp-body');

    function badgeClass(s) {
        return { WIN:'badge-win', LOSS:'badge-loss',
                 CANCELLED:'badge-cancelled', BREAKEVEN:'badge-breakeven' }[s] || '';
    }

    function row(label, value, cls='') {
        return `<div class="trade-row"><span class="tk">${label}</span>
                <span class="tv ${cls}">${value}</span></div>`;
    }

    function showPanel(list) {
        const t = list[0]; // primary trade for price lines
        drawLines(t);

        let html = '';
        list.forEach((t, i) => {
            if (i > 0) html += '<hr class="sep">';
            const slDist  = Math.abs(t.entry - t.sl).toFixed(2);
            const tpDist  = Math.abs(t.entry - t.tp).toFixed(2);
            html +=
                row('Trade',     `#${t.no} — ${t.tipe}`) +
                row('Pair',      t.simbol) +
                row('Direction', t.direction, t.direction==='BUY'?'up':'down') +
                row('Status',    t.status, badgeClass(t.status)) +
                row('PnL',       t.pnl, t.pnl.startsWith('-')?'down':'up') +
                row('RR',        t.rr) +
                '<hr class="sep">' +
                row('Entry',  t.entry.toFixed(3)) +
                row('SL',     `${t.sl.toFixed(3)} <span style="color:#848e9c;font-weight:400">(${slDist})</span>`, 'down') +
                row('TP',     `${t.tp.toFixed(3)} <span style="color:#848e9c;font-weight:400">(${tpDist})</span>`, 'up');
        });

        ptitle.textContent = list.length > 1 ? `${list.length} Trades @ candle ini` : 'Trade Detail';
        pbody.innerHTML = html;
        panel.style.display = 'block';
    }

    function hidePanel() {
        panel.style.display = 'none';
        clearLines();
    }

    // ── Crosshair events ──────────────────────────────────────────────────────
    function updateOHLC(d) {
        if (!d) return;
        document.getElementById('st-o').textContent = d.open.toFixed(3);
        document.getElementById('st-h').textContent = d.high.toFixed(3);
        document.getElementById('st-l').textContent = d.low.toFixed(3);
        document.getElementById('st-c').textContent = d.close.toFixed(3);
        const diff = d.close - d.open, pct = (diff/d.open)*100;
        const el = document.getElementById('st-d');
        el.textContent = `${diff>=0?'+':''}${diff.toFixed(3)} (${pct.toFixed(2)}%)`;
        el.className = `sv ${diff>=0?'up':'down'}`;
    }

    chart.subscribeCrosshairMove(param => {
        if (param.time) {
            const d = param.seriesData.get(candleSeries);
            if (d) updateOHLC(d);

            const nearby = tradeByTime[param.time];
            if (nearby && nearby.length) showPanel(nearby);
            else hidePanel();
        } else {
            hidePanel();
        }
    });
})();
</script>
</body>
</html>
