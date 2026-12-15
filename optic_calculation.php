<?php
# Kalkulator redaman FO: menghitung estimasi splitter PLC dan FBT tanpa menampilkan halaman di navbar.
require_once __DIR__ . '/auth.php';

$connection = billing_db_connect();
$odpId = filter_var($_GET['odp_id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$odp = null;
if ($odpId !== false && $odpId !== null) {
    $odpStmt = mysqli_prepare(
        $connection,
        'SELECT id, nama, splitter_ratio FROM odp WHERE id = ?' . billing_odp_scope_sql()
    );
    if (!$odpStmt) {
        http_response_code(500);
        die('Gagal menyiapkan data ODP: ' . htmlspecialchars(mysqli_error($connection), ENT_QUOTES, 'UTF-8'));
    }
    mysqli_stmt_bind_param($odpStmt, 'i', $odpId);
    if (!mysqli_stmt_execute($odpStmt)) {
        $error = mysqli_stmt_error($odpStmt);
        mysqli_stmt_close($odpStmt);
        http_response_code(500);
        die('Gagal mengambil data ODP: ' . htmlspecialchars($error, ENT_QUOTES, 'UTF-8'));
    }
    $odpResult = mysqli_stmt_get_result($odpStmt);
    $odp = $odpResult ? mysqli_fetch_assoc($odpResult) : null;
    mysqli_stmt_close($odpStmt);
    if (!$odp) {
        http_response_code(404);
        die('ODP tidak ditemukan atau tidak dapat diakses.');
    }
}

$plcRatio = (int) ($odp['splitter_ratio'] ?? 8);
$plcRatios = [2 => '3,7', 4 => '7,3', 8 => '10,5', 16 => '13,7', 32 => '17,1', 64 => '20,5'];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <title>Optic Calculation - ASA</title>
    <link href="vendor/fontawesome-free/css/all.min.css" rel="stylesheet" type="text/css">
    <link href="https://fonts.googleapis.com/css?family=Nunito:200,200i,400,400i,600,600i,700,700i,800,800i,900,900i" rel="stylesheet">
    <link href="css/sb-admin-2.min.css" rel="stylesheet">
    <link href="css/responsive-admin.css" rel="stylesheet">
    <style>
        body {
            min-height: 100vh;
            color: #d7e5e8;
            background:
                radial-gradient(ellipse at 12% 18%, rgba(12, 125, 130, .25), transparent 34rem),
                radial-gradient(ellipse at 90% 85%, rgba(232, 157, 76, .12), transparent 30rem),
                #0c1d27;
        }
        .calculator-shell { max-width: 1120px; padding-top: 2rem; padding-bottom: 1.25rem; }
        .calculator-topline { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 1rem; margin-bottom: 1.25rem; color: #a9bdc2; font-size: .75rem; letter-spacing: .1em; }
        .calculator-topline strong { color: #f1f8f8; }
        .tool-status { color: #9fdbcd; letter-spacing: .04em; }
        .calculator-layout { display: grid; grid-template-columns: minmax(230px, .75fr) minmax(0, 1.65fr); gap: 1.25rem; align-items: stretch; }
        .calculator-identity {
            position: relative;
            display: flex;
            min-height: 100%;
            flex-direction: column;
            justify-content: space-between;
            overflow: hidden;
            padding: 2rem 1.7rem;
            border: 1px solid rgba(168, 207, 204, .18);
            border-radius: 1.2rem;
            background: linear-gradient(150deg, rgba(20, 66, 75, .96), rgba(13, 36, 47, .98) 66%);
            box-shadow: 0 1.25rem 3rem rgba(0, 0, 0, .2);
        }
        .calculator-identity:after { position: absolute; right: -5rem; bottom: 4rem; width: 15rem; height: 15rem; border: 1px solid rgba(123, 211, 191, .13); border-radius: 50%; content: ""; }
        .fiber-mark { position: relative; display: grid; width: 4rem; height: 4rem; place-items: center; margin-bottom: 2rem; border: 1px solid rgba(148, 224, 204, .45); border-radius: 1.1rem; color: #b7f0dc; font-size: 1.55rem; background: rgba(99, 194, 169, .1); }
        .fiber-mark:after { position: absolute; inset: .45rem; border: 1px dashed rgba(148, 224, 204, .35); border-radius: .75rem; content: ""; }
        .identity-kicker { color: #8ed6c4; font-size: .68rem; font-weight: 800; letter-spacing: .16em; }
        .identity-title { margin: .8rem 0 1rem; color: #f1f8f8; font-size: 2.15rem; font-weight: 800; line-height: 1.1; }
        .identity-copy { max-width: 19rem; color: #b4c8cb; line-height: 1.7; }
        .identity-rule { width: 3rem; height: 3px; margin: 1.5rem 0; border-radius: 3px; background: #e3aa65; }
        .identity-note { position: relative; z-index: 1; padding-top: 1rem; border-top: 1px solid rgba(168, 207, 204, .2); color: #c5d5d7; font-size: .8rem; line-height: 1.6; }
        .calculator-card { max-width: none; margin: 0; border: 1px solid #e4edef; border-radius: 1.2rem; background: #f8fbfb; color: #344a52; }
        .calculator-card .card-body { padding: 2rem; }
        .calc-kicker { color: #548087; font-size: .68rem; font-weight: 800; letter-spacing: .13em; }
        .calculator-title { margin-top: .5rem; color: #173c48; font-weight: 800; }
        .calculator-subtitle { color: #71868b; }
        .mode-button { margin-right: .4rem; padding: .8rem; border: 1px solid #d9e5e7; border-radius: .65rem; background: #fff; color: #63777c; font-weight: 700; transition: background .15s, color .15s, border-color .15s; }
        .mode-button:last-child { margin-right: 0; }
        .mode-button.active { border-color: #116f75; background: #116f75; color: #fff; box-shadow: 0 .4rem .8rem rgba(17, 111, 117, .18); }
        .calculator-card label { color: #52696f; font-size: .86rem; font-weight: 700; }
        .calculator-card .form-control { border-color: #d8e3e5; border-radius: .6rem; color: #263d44; }
        .calculator-card .form-control:focus { border-color: #2a9290; box-shadow: 0 0 0 .2rem rgba(42, 146, 144, .14); }
        .calculate-button { border: 0; border-radius: .65rem; background: #116f75; box-shadow: 0 .5rem 1rem rgba(17, 111, 117, .18); }
        .calculate-button:hover, .calculate-button:focus { background: #0b5c62; }
        .result-card { display: none; border: 1px solid #c8e4da; border-radius: .7rem; background: #eaf7f1; color: #285d4f; }
        .calculation-note { color: #71868b; line-height: 1.6; }
        .return-link { border-color: #b9c9cc; border-radius: .55rem; color: #48646b; }
        .calculator-footer { padding-top: 1rem; color: #8ca2a7; text-align: center; font-size: .75rem; }
        @media (max-width: 767.98px) {
            .calculator-shell { padding-top: 1rem; }
            .calculator-layout { grid-template-columns: minmax(0, 1fr); }
            .calculator-identity { min-height: 0; padding: 1.4rem; }
            .identity-title { font-size: 1.75rem; }
            .identity-note { margin-top: 1.5rem; }
            .calculator-card .card-body { padding: 1.3rem; }
        }
        @media (max-width: 575.98px) {
            .calculator-topline { align-items: flex-start; font-size: .64rem; }
            .tool-status { text-align: right; }
        }
    </style>
</head>
<body>
    <main class="container calculator-shell">
        <div class="calculator-topline">
            <strong><i class="fas fa-network-wired mr-2"></i>ASA <span class="font-weight-normal">/ NETWORK TOOLS</span></strong>
            <span class="tool-status"><i class="fas fa-circle mr-1"></i> ANUGRAH SIGNAL ABADI</span>
        </div>
        <div class="calculator-layout">
            <aside class="calculator-identity">
                <div>
                    <div class="fiber-mark" aria-hidden="true"><i class="fas fa-wave-square"></i></div>
                    <div class="identity-kicker">OPTICAL NETWORK · FIELD DESK</div>
                    <h2 class="identity-title">Hitung link,<br>pahami TELECOM<br>ADMINTELECOM.</h2>
                    <p class="identity-copy">Perkiraan cepat untuk membantu perencanaan splitter dan pemeriksaan jalur fiber optik.</p>
                    <div class="identity-rule"></div>
                </div>
               </aside>
            <div class="card shadow calculator-card">
                <div class="card-body p-4 p-md-5">
                    <div class="mb-4">
                        <div class="calc-kicker">ASA FIELD CALCULATOR · FO</div>
                        <h1 class="h3 calculator-title mb-2">Kalkulator Link Optik</h1>
                        <p class="calculator-subtitle mb-0">Estimasi redaman splitter PLC dan FBT.</p>
                    </div>
                    <?php if ($odp): ?>
                        <div class="alert alert-info">
                            ODP pelanggan: <strong><?= htmlspecialchars($odp['nama'], ENT_QUOTES, 'UTF-8'); ?></strong>
                            <?php if ($odp['splitter_ratio'] !== null): ?>
                                · Splitter terdaftar 1:<?= (int) $odp['splitter_ratio']; ?>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <div class="row no-gutters mb-4" role="tablist" aria-label="Jenis splitter optik">
                        <button class="col mode-button active" id="plc-mode" type="button" role="tab" aria-selected="true">PLC (Even)</button>
                        <button class="col mode-button" id="fbt-mode" type="button" role="tab" aria-selected="false">FBT (Ratio)</button>
                    </div>

                <section id="plc-panel" aria-labelledby="plc-mode">
                    <div class="form-group">
                        <label for="plc-input-power">Input Power (dBm)</label>
                        <input id="plc-input-power" class="form-control form-control-lg" type="number" step="any" min="-100" max="50" placeholder="Contoh: 3 atau -15">
                    </div>
                    <div class="form-group">
                        <label for="plc-ratio">Pilih Splitter (1:N)</label>
                        <select id="plc-ratio" class="form-control form-control-lg">
                            <?php foreach ($plcRatios as $ratio => $loss): ?>
                                <option value="<?= $ratio; ?>" <?= $plcRatio === $ratio ? 'selected' : ''; ?>>1:<?= $ratio; ?> (Redaman ~<?= $loss; ?> dB)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="plc-connector-loss">Estimasi Sambungan/Konektor (dB)</label>
                        <input id="plc-connector-loss" class="form-control form-control-lg" type="number" step="any" min="0" max="30" value="0.5">
                    </div>
                    <button id="calculate-plc" class="btn btn-primary btn-lg btn-block font-weight-bold calculate-button" type="button"><i class="fas fa-wave-square mr-2"></i>Hitung estimasi PLC</button>
                </section>

                <section id="fbt-panel" class="d-none" aria-labelledby="fbt-mode">
                    <div class="form-group">
                        <label for="fbt-input-power">Input Power (dBm)</label>
                        <input id="fbt-input-power" class="form-control form-control-lg" type="number" step="any" min="-100" max="50" placeholder="Contoh: 3 atau -15">
                    </div>
                    <div class="form-group">
                        <label for="fbt-ratio">Pilih Ratio Tap (%)</label>
                        <select id="fbt-ratio" class="form-control form-control-lg">
                            <option value="1">1 : 99</option>
                            <option value="2">2 : 98</option>
                            <option value="5">5 : 95</option>
                            <option value="10">10 : 90</option>
                            <option value="15">15 : 85</option>
                            <option value="20">20 : 80</option>
                            <option value="30">30 : 70</option>
                            <option value="40">40 : 60</option>
                            <option value="50">50 : 50</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="fbt-connector-loss">Estimasi Sambungan/Konektor (dB)</label>
                        <input id="fbt-connector-loss" class="form-control form-control-lg" type="number" step="any" min="0" max="30" value="0.5">
                    </div>
                    <button id="calculate-fbt" class="btn btn-primary btn-lg btn-block font-weight-bold calculate-button" type="button"><i class="fas fa-wave-square mr-2"></i>Hitung estimasi FBT</button>
                </section>

                <div id="calculation-error" class="alert alert-danger mt-3 d-none" role="alert"></div>
                <div id="calculation-result" class="alert alert-success result-card mt-3" role="status" aria-live="polite"></div>
                <p class="small calculation-note mt-4 mb-0">splitter itu estimasi standar industri hasilnya bisa aja berbeda karena panjang kabel, sambungan, konektor, dan kondisi perangkat.</p>
                <div class="text-center mt-4">
                    <?php if ($odp): ?>
                        <a class="btn btn-outline-secondary return-link" href="odp.php"><i class="fas fa-arrow-left mr-1"></i>Kembali ke ODP</a>
                    <?php else: ?>
                        <a class="btn btn-outline-secondary return-link" href="tables.php"><i class="fas fa-arrow-left mr-1"></i>Kembali ke daftar pelanggan</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        </div>
        <footer class="calculator-footer">© <?= date('Y'); ?> ASA · Kalkulator internal untuk estimasi jaringan fiber optik.</footer>
    </main>
    <script>
        const plcMode = document.getElementById('plc-mode');
        const fbtMode = document.getElementById('fbt-mode');
        const plcPanel = document.getElementById('plc-panel');
        const fbtPanel = document.getElementById('fbt-panel');
        const result = document.getElementById('calculation-result');
        const errorBox = document.getElementById('calculation-error');
        const plcLossByRatio = { 2: 3.7, 4: 7.3, 8: 10.5, 16: 13.7, 32: 17.1, 64: 20.5 };

        function selectMode(mode) {
            const isPlc = mode === 'plc';
            plcPanel.classList.toggle('d-none', !isPlc);
            fbtPanel.classList.toggle('d-none', isPlc);
            plcMode.classList.toggle('active', isPlc);
            fbtMode.classList.toggle('active', !isPlc);
            plcMode.setAttribute('aria-selected', String(isPlc));
            fbtMode.setAttribute('aria-selected', String(!isPlc));
            result.style.display = 'none';
            errorBox.classList.add('d-none');
        }

        function readNonNegativeLoss(inputId) {
            const field = document.getElementById(inputId);
            const loss = Number(field.value);
            if (field.value.trim() === '' || !Number.isFinite(loss) || loss < 0 || loss > 30) {
                throw new Error('Isi estimasi sambungan/konektor antara 0 sampai 30 dB.');
            }
            return loss;
        }

        function readInputPower(inputId) {
            const field = document.getElementById(inputId);
            const power = Number(field.value);
            if (field.value.trim() === '' || !Number.isFinite(power) || power < -100 || power > 50) {
                throw new Error('Isi input power antara -100 sampai 50 dBm.');
            }
            return power;
        }

        function showResult(lines) {
            errorBox.classList.add('d-none');
            result.replaceChildren();
            lines.forEach(function (line, index) {
                const row = document.createElement('div');
                if (index === 0) row.className = 'font-weight-bold';
                row.textContent = line;
                result.appendChild(row);
            });
            result.style.display = 'block';
        }

        function showError(error) {
            result.style.display = 'none';
            errorBox.textContent = error instanceof Error ? error.message : 'Perhitungan tidak dapat dilakukan.';
            errorBox.classList.remove('d-none');
        }

        function formatDb(value) {
            return value.toLocaleString('id-ID', { maximumFractionDigits: 2 }) + ' dB';
        }

        plcMode.addEventListener('click', function () { selectMode('plc'); });
        fbtMode.addEventListener('click', function () { selectMode('fbt'); });
        document.getElementById('calculate-plc').addEventListener('click', function () {
            try {
                const inputPower = readInputPower('plc-input-power');
                const ratio = Number(document.getElementById('plc-ratio').value);
                const connectorLoss = readNonNegativeLoss('plc-connector-loss');
                const splitterLoss = plcLossByRatio[ratio];
                const totalLoss = splitterLoss + connectorLoss;
                showResult([
                    'Redaman splitter PLC 1:' + ratio + ': ' + formatDb(splitterLoss),
                    'Total redaman estimasi: ' + formatDb(totalLoss),
                    'Estimasi output power: ' + (inputPower - totalLoss).toLocaleString('id-ID', { maximumFractionDigits: 2 }) + ' dBm'
                ]);
            } catch (error) {
                showError(error);
            }
        });
        document.getElementById('calculate-fbt').addEventListener('click', function () {
            try {
                const inputPower = readInputPower('fbt-input-power');
                const tapPercent = Number(document.getElementById('fbt-ratio').value);
                const connectorLoss = readNonNegativeLoss('fbt-connector-loss');
                const throughPercent = 100 - tapPercent;
                const tapLoss = -10 * Math.log10(tapPercent / 100);
                const throughLoss = -10 * Math.log10(throughPercent / 100);
                showResult([
                    'Cabang tap ' + tapPercent + '%: redaman ' + formatDb(tapLoss + connectorLoss) +
                        ', output ' + (inputPower - tapLoss - connectorLoss).toLocaleString('id-ID', { maximumFractionDigits: 2 }) + ' dBm',
                    'Cabang tembus ' + throughPercent + '%: redaman ' + formatDb(throughLoss + connectorLoss) +
                        ', output ' + (inputPower - throughLoss - connectorLoss).toLocaleString('id-ID', { maximumFractionDigits: 2 }) + ' dBm'
                ]);
            } catch (error) {
                showError(error);
            }
        });
    </script>
</body>
</html>
