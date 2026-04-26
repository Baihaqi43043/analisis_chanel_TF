<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('memory_limit', '128M');

$csvFile    = __DIR__ . '/XAUUSD60.csv';
$candleData = [];
$volumeData = [];
$errors     = [];

if (!file_exists($csvFile)) {
    $errors[] = "File tidak ditemukan: $csvFile";
} else {
    $handle = fopen($csvFile, 'r');
    if (!$handle) {
        $errors[] = "Gagal membuka file CSV.";
    } else {
        while (($line = fgets($handle)) !== false) {
            $parts = explode("\t", trim($line));
            if (count($parts) < 5) continue;

            // Filter dari 2025 ke atas
            if (substr($parts[0], 0, 4) < '2025') continue;

            $timestamp = strtotime($parts[0]);
            if (!$timestamp) continue;

            $open  = (float) $parts[1];
            $high  = (float) $parts[2];
            $low   = (float) $parts[3];
            $close = (float) $parts[4];
            $vol   = isset($parts[5]) ? (float) $parts[5] : 0;

            $candleData[] = ['time' => $timestamp, 'open' => $open, 'high' => $high, 'low' => $low, 'close' => $close];
            $volumeData[] = [
                'time'  => $timestamp,
                'value' => $vol,
                'color' => $close >= $open ? 'rgba(8,153,129,0.3)' : 'rgba(242,54,69,0.3)',
            ];
        }
        fclose($handle);
    }
}

$totalBars  = count($candleData);
$lastCandle = $totalBars > 0 ? $candleData[$totalBars - 1] : null;
$candleJson = json_encode($candleData);
$volumeJson = json_encode($volumeData);

function fmt($n, $d = 3) { return number_format($n, $d, '.', ''); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>XAUUSD Chart 2025</title>
    <script src="https://unpkg.com/lightweight-charts@4.2.0/dist/lightweight-charts.standalone.production.js"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg-color: #131722;
            --container-bg: #1e222d;
            --text-color: #d1d4dc;
            --accent-color: #2962ff;
            --border-color: #363c4e;
        }
        body {
            margin: 0; padding: 0;
            background-color: var(--bg-color);
            color: var(--text-color);
            font-family: 'Inter', sans-serif;
            overflow: hidden;
            display: flex; flex-direction: column; height: 100vh;
        }
        header {
            height: 50px;
            background-color: var(--container-bg);
            border-bottom: 1px solid var(--border-color);
            display: flex; align-items: center; padding: 0 20px;
            justify-content: space-between;
        }
        .logo-section { display: flex; align-items: center; gap: 10px; }
        .symbol-badge {
            background-color: var(--accent-color); color: white;
            padding: 4px 8px; border-radius: 4px; font-weight: 600; font-size: 14px;
        }
        .title { font-size: 18px; font-weight: 600; letter-spacing: -0.5px; }
        #file-info { font-size: 12px; color: #848e9c; }
        main { flex: 1; position: relative; background-color: var(--bg-color); }
        #chart-container { width: 100%; height: 100%; }
        .error-box {
            background: #3a1a1a; border: 1px solid #f23645; color: #f23645;
            padding: 15px 20px; margin: 20px; border-radius: 6px; font-size: 13px;
        }
        .stats-panel {
            position: absolute; top: 20px; left: 20px;
            background: rgba(30,34,45,0.85); backdrop-filter: blur(8px);
            padding: 15px; border-radius: 8px; border: 1px solid var(--border-color);
            z-index: 10; pointer-events: none; min-width: 200px;
        }
        .stat-item { display: flex; justify-content: space-between; margin-bottom: 5px; font-size: 13px; }
        .stat-label { color: #848e9c; }
        .stat-value { font-weight: 600; }
        .stat-value.up   { color: #089981; }
        .stat-value.down { color: #f23645; }
        footer {
            height: 30px; background-color: var(--container-bg);
            border-top: 1px solid var(--border-color);
            display: flex; align-items: center; padding: 0 20px;
            font-size: 11px; color: #848e9c;
        }
    </style>
</head>
<body>

<?php if (!empty($errors)): ?>
    <div class="error-box">
        <strong>Error:</strong><br>
        <?= implode('<br>', array_map('htmlspecialchars', $errors)) ?>
    </div>
<?php endif; ?>

<header>
    <div class="logo-section">
        <div class="symbol-badge">XAUUSD</div>
        <div class="title">Gold / US Dollar • 1H • 2025–2026</div>
    </div>
    <span id="file-info">
        <?php if ($totalBars > 0): ?>
            XAUUSD60.csv — <?= number_format($totalBars) ?> bars (2025–2026)
        <?php else: ?>
            Tidak ada data 2025 atau file tidak ditemukan
        <?php endif; ?>
    </span>
</header>

<main>
    <?php if ($totalBars > 0): ?>
    <div class="stats-panel">
        <div class="stat-item">
            <span class="stat-label">Open</span>
            <span id="st-open" class="stat-value"><?= $lastCandle ? fmt($lastCandle['open']) : '-' ?></span>
        </div>
        <div class="stat-item">
            <span class="stat-label">High</span>
            <span id="st-high" class="stat-value"><?= $lastCandle ? fmt($lastCandle['high']) : '-' ?></span>
        </div>
        <div class="stat-item">
            <span class="stat-label">Low</span>
            <span id="st-low" class="stat-value"><?= $lastCandle ? fmt($lastCandle['low']) : '-' ?></span>
        </div>
        <div class="stat-item">
            <span class="stat-label">Close</span>
            <span id="st-close" class="stat-value"><?= $lastCandle ? fmt($lastCandle['close']) : '-' ?></span>
        </div>
        <div class="stat-item">
            <span class="stat-label">Change</span>
            <?php
                $diff = $lastCandle ? $lastCandle['close'] - $lastCandle['open'] : 0;
                $pct  = $lastCandle ? ($diff / $lastCandle['open']) * 100 : 0;
                $cls  = $diff >= 0 ? 'up' : 'down';
                $sign = $diff >= 0 ? '+' : '';
            ?>
            <span id="st-change" class="stat-value <?= $cls ?>">
                <?= $lastCandle ? "{$sign}" . fmt($diff) . ' (' . fmt($pct, 2) . '%)' : '-' ?>
            </span>
        </div>
    </div>
    <?php endif; ?>

    <div id="chart-container"></div>
</main>

<footer>
    <div>XAUUSD60.csv • 2025–2026 • <?= $totalBars ?> bars loaded</div>
</footer>

<script>
    (function () {
        const candleData = <?= $candleJson ?>;
        const volumeData = <?= $volumeJson ?>;

        if (!candleData.length) {
            document.getElementById('chart-container').innerHTML =
                '<div style="color:#f23645;padding:40px;font-size:14px;">Tidak ada data untuk ditampilkan.</div>';
            return;
        }

        const container = document.getElementById('chart-container');

        const chart = LightweightCharts.createChart(container, {
            layout: { background: { color: '#131722' }, textColor: '#d1d4dc' },
            grid: {
                vertLines: { color: 'rgba(42,46,57,0.5)' },
                horzLines: { color: 'rgba(42,46,57,0.5)' },
            },
            crosshair: { mode: LightweightCharts.CrosshairMode.Normal },
            rightPriceScale: { borderColor: 'rgba(197,203,206,0.8)' },
            timeScale: { borderColor: 'rgba(197,203,206,0.8)', timeVisible: true, secondsVisible: false },
        });

        const candleSeries = chart.addCandlestickSeries({
            upColor: '#089981', downColor: '#f23645',
            borderVisible: false, wickUpColor: '#089981', wickDownColor: '#f23645',
        });

        const volumeSeries = chart.addHistogramSeries({
            color: '#26a69a', priceFormat: { type: 'volume' }, priceScaleId: '',
        });
        volumeSeries.priceScale().applyOptions({ scaleMargins: { top: 0.8, bottom: 0 } });

        candleSeries.setData(candleData);
        volumeSeries.setData(volumeData);
        chart.timeScale().fitContent();

        window.addEventListener('resize', () => {
            chart.applyOptions({ width: container.clientWidth, height: container.clientHeight });
        });

        function updateStats(d) {
            if (!d) return;
            document.getElementById('st-open').textContent  = d.open.toFixed(3);
            document.getElementById('st-high').textContent  = d.high.toFixed(3);
            document.getElementById('st-low').textContent   = d.low.toFixed(3);
            document.getElementById('st-close').textContent = d.close.toFixed(3);
            const diff = d.close - d.open;
            const pct  = (diff / d.open) * 100;
            const el   = document.getElementById('st-change');
            if (el) {
                el.textContent = `${diff >= 0 ? '+' : ''}${diff.toFixed(3)} (${pct.toFixed(2)}%)`;
                el.className   = `stat-value ${diff >= 0 ? 'up' : 'down'}`;
            }
        }

        chart.subscribeCrosshairMove(param => {
            if (param.time) {
                const d = param.seriesData.get(candleSeries);
                if (d) updateStats(d);
            }
        });
    })();
</script>
</body>
</html>
