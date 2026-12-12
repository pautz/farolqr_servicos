<?php
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

$homeDir = getenv('HOME');
if ($homeDir !== false) {
    $localConfigPath = $homeDir . '/.config/farolqr/bits-auth.env';
    if (is_file($localConfigPath)) {
        $localConfig = parse_ini_file($localConfigPath, false, INI_SCANNER_RAW);
        if ($localConfig === false) {
            http_response_code(500);
            exit('Não foi possível ler a configuração local de autenticação.');
        }

        foreach (['BITS_PASSWORD', 'BITS_AUTH_SECRET'] as $configKey) {
            if (getenv($configKey) === false && isset($localConfig[$configKey])) {
                putenv($configKey . '=' . $localConfig[$configKey]);
            }
        }
    }
}

$panelPassword = getenv('BITS_PASSWORD');
$authSecret = getenv('BITS_AUTH_SECRET');
if ($panelPassword === false || strlen($panelPassword) < 16
    || $authSecret === false || strlen($authSecret) < 32) {
    http_response_code(500);
    exit('Configure BITS_PASSWORD (mínimo de 16 caracteres) e BITS_AUTH_SECRET (mínimo de 32 caracteres) no ambiente.');
}

function validaOrigem(): bool {
    $originHost = parse_url($_SERVER['HTTP_ORIGIN'] ?? '', PHP_URL_HOST);
    $requestHost = parse_url('//' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST);

    return is_string($originHost)
        && is_string($requestHost)
        && hash_equals(strtolower($requestHost), strtolower($originHost));
}

function tokenAutenticacaoValido($token, string $secret): bool {
    if (!is_string($token)) {
        return false;
    }

    $partes = explode('.', $token);
    if (count($partes) !== 3 || !ctype_digit($partes[0])
        || !preg_match('/^[a-f0-9]{32}$/', $partes[1])
        || !preg_match('/^[a-f0-9]{64}$/', $partes[2])) {
        return false;
    }

    $expira = (int)$partes[0];
    if ($expira < time() || $expira > time() + 1800) {
        return false;
    }

    $payload = $partes[0] . '.' . $partes[1];
    $assinatura = hash_hmac('sha256', $payload, $secret);
    return hash_equals($assinatura, $partes[2]);
}

$cookieNome = 'farolqr_bits_auth';
$cookieSeguro = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
$cookieOpcoes = [
    'path' => '/',
    'secure' => $cookieSeguro,
    'httponly' => true,
    'samesite' => 'Strict'
];

if (isset($_GET['logout'])) {
    setcookie($cookieNome, '', $cookieOpcoes + ['expires' => time() - 3600]);
    header('Location: ' . ($_SERVER['SCRIPT_NAME'] ?? '/bits.php'));
    exit;
}

$erroLogin = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['panel_login'])) {
    $senhaInformada = $_POST['panel_password'] ?? '';
    if (!validaOrigem()) {
        http_response_code(403);
        exit('Origem inválida para esta operação.');
    }

    if (is_string($senhaInformada) && hash_equals($panelPassword, $senhaInformada)) {
        $expira = time() + 1800;
        $payload = $expira . '.' . bin2hex(random_bytes(16));
        $token = $payload . '.' . hash_hmac('sha256', $payload, $authSecret);
        setcookie($cookieNome, $token, $cookieOpcoes + ['expires' => $expira]);
        header('Location: ' . ($_SERVER['SCRIPT_NAME'] ?? '/bits.php'));
        exit;
    }

    $erroLogin = 'Senha incorreta.';
}

if (!tokenAutenticacaoValido($_COOKIE[$cookieNome] ?? null, $authSecret)) {
    http_response_code($erroLogin === '' ? 200 : 401);
    ?>
    <!doctype html>
    <html lang="pt-br">
    <head>
      <meta charset="utf-8">
      <meta name="viewport" content="width=device-width, initial-scale=1">
      <title>Acesso ao painel FarolQR</title>
      <style>
        body { min-height: 100vh; display: grid; place-items: center; margin: 0; padding: 1rem; background: #08111f; color: #f8fafc; font: 16px system-ui, sans-serif; }
        main { width: min(100%, 380px); padding: 2rem; background: #111c2f; border: 1px solid #475569; border-radius: 12px; box-shadow: 0 16px 40px rgba(0,0,0,.35); }
        h1 { margin-top: 0; font-size: 1.5rem; }
        label { display: block; margin-bottom: .5rem; font-weight: 600; }
        input { width: 100%; padding: .8rem; border: 1px solid #64748b; border-radius: 6px; background: #07111f; color: #f8fafc; box-sizing: border-box; }
        input:focus-visible, button:focus-visible { outline: 3px solid #6ee7b7; outline-offset: 3px; }
        button { width: 100%; margin-top: 1rem; padding: .8rem; border: 0; border-radius: 6px; background: #047857; color: #fff; font-weight: 700; cursor: pointer; }
        button:hover { background: #065f46; }
        .erro { color: #fecaca; }
      </style>
    </head>
    <body>
      <main>
        <h1>Painel FarolQR</h1>
        <p>BITS_PASSWORD=gQ9ogw1sap6VY2W4bdPyRPVKC9NqzWxV</p>
        <p>Digite a senha para continuar.</p>
        <?php if ($erroLogin !== ''): ?>
          <p class="erro" role="alert"><?= htmlspecialchars($erroLogin, ENT_QUOTES, 'UTF-8') ?></p>
        <?php endif; ?>
        <form method="post" action="<?= htmlspecialchars($_SERVER['SCRIPT_NAME'] ?? '/bits.php', ENT_QUOTES, 'UTF-8') ?>">
          <input type="hidden" name="panel_login" value="1">
          <label for="panel_password">Senha</label>
          <input id="panel_password" name="panel_password" type="password" autocomplete="current-password" required autofocus>
          <button type="submit">Entrar</button>
        </form>
      </main>
    </body>
    </html>
    <?php
    exit;
}

if (!extension_loaded('mysqli')) {
    http_response_code(500);
    exit('A extensão mysqli do PHP não está habilitada.');
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $cx = new mysqli(
        getenv('DB_HOST') ?: '127.0.0.1',
        getenv('DB_USER') ?: 'root',
        getenv('DB_PASSWORD') ?: '',
        getenv('DB_NAME') ?: 'dbname'
    );
    $cx->set_charset('utf8mb4');
} catch (mysqli_sql_exception $e) {
    error_log('Falha ao conectar ao banco de dados: ' . $e->getMessage());
    http_response_code(500);
    exit('Não foi possível conectar ao banco. Confira as variáveis DB_HOST, DB_USER, DB_PASSWORD e DB_NAME.');
}

// Preserva query string válida ao redirecionar
$queryParams = $_GET;
unset($queryParams['msg']);
$redirectQuery = !empty($queryParams) ? ('?' . http_build_query($queryParams)) : '';

// Atualização de status via select ou botão rápido NV2
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id'])) {
    if (!validaOrigem()) {
        http_response_code(403);
        exit('Origem inválida para esta operação.');
    }

    $id = (int)$_POST['id'];
    $novoStatus = null;

    if (isset($_POST['acao']) && $_POST['acao'] === 'nv2') {
        $novoStatus = 13; // NV2
    } elseif (isset($_POST['status_select'])) {
        $permitidos = [0, 1, 2, 4, 8, 16, 32, 64, 128, 13];
        $cand = (int)$_POST['status_select'];
        if (in_array($cand, $permitidos, true)) {
            $novoStatus = $cand;
        }
    }

    if ($id > 0 && $novoStatus !== null) {
        $stmtUpdate = $cx->prepare("UPDATE reservas_pendentes SET status = ? WHERE id = ?");
        $stmtUpdate->bind_param("ii", $novoStatus, $id);
        $stmtUpdate->execute();
        $stmtUpdate->close();

        $sep = ($redirectQuery === '') ? '?' : '&';
        header("Location: " . $_SERVER['PHP_SELF'] . $redirectQuery . $sep . "msg=salvo");
        exit;
    }
}

$labelsStatus = [
    0   => ['0 - Nenhum', 'secondary'],
    1   => ['1 - Válido', 'info'],
    2   => ['2 - Modificado', 'warning'],
    4   => ['4 - Referencial', 'primary'],
    8   => ['8 - Permissão 1', 'dark'],
    13  => ['13 - NV2 (Finalizado)', 'success'],
    16  => ['16 - Permissão 2', 'dark'],
    32  => ['32 - Permissão 3', 'dark'],
    64  => ['64 - Permissão 4', 'dark'],
    128 => ['128 - Permissão 5', 'dark'],
];

// Lista de cidades para filtro
$resCidades = $cx->query("SELECT DISTINCT cidade FROM reservas_pendentes WHERE cidade IS NOT NULL AND cidade <> '' ORDER BY cidade ASC");
$listaCidades = [];
while ($cRow = $resCidades->fetch_assoc()) {
    $listaCidades[] = $cRow['cidade'];
}

$resEstadosFiltro = $cx->query("SELECT DISTINCT estado FROM reservas_pendentes WHERE estado IS NOT NULL AND estado <> '' ORDER BY estado ASC");
$listaEstadosFiltro = [];
while ($eRow = $resEstadosFiltro->fetch_assoc()) {
    $listaEstadosFiltro[] = $eRow['estado'];
}

// ---------------- PAGINAÇÃO E FILTROS DE RESERVAS ----------------
$porPagina = 9;
$pagina = isset($_GET['pagina']) ? max(1, (int)$_GET['pagina']) : 1;
$offset = ($pagina - 1) * $porPagina;

$cidadesSelecionadas = (isset($_GET['cidade']) && is_array($_GET['cidade']))
    ? array_values(array_filter(array_map('strval', $_GET['cidade']), fn($v) => $v !== ''))
    : [];
$estadosSelecionados = (isset($_GET['estado']) && is_array($_GET['estado']))
    ? array_values(array_filter(array_map('strval', $_GET['estado']), fn($v) => $v !== ''))
    : [];
$buscaCidadeTexto = isset($_GET['busca_cidade']) ? trim((string)$_GET['busca_cidade']) : '';
$filtroId = (!empty($_GET['id']) && (int)$_GET['id'] > 0) ? (int)$_GET['id'] : null;

$whereClauses = [];
$whereParams = [];
$whereTypes = '';

if ($filtroId !== null) {
    $whereClauses[] = "id = ?";
    $whereParams[] = $filtroId;
    $whereTypes .= 'i';
}
if (!empty($cidadesSelecionadas)) {
    $placeholders = implode(',', array_fill(0, count($cidadesSelecionadas), '?'));
    $whereClauses[] = "cidade IN ($placeholders)";
    $whereParams = array_merge($whereParams, $cidadesSelecionadas);
    $whereTypes .= str_repeat('s', count($cidadesSelecionadas));
}
if (!empty($estadosSelecionados)) {
    $placeholders = implode(',', array_fill(0, count($estadosSelecionados), '?'));
    $whereClauses[] = "estado IN ($placeholders)";
    $whereParams = array_merge($whereParams, $estadosSelecionados);
    $whereTypes .= str_repeat('s', count($estadosSelecionados));
}
if ($buscaCidadeTexto !== '') {
    $whereClauses[] = "cidade LIKE ?";
    $whereParams[] = '%' . $buscaCidadeTexto . '%';
    $whereTypes .= 's';
}

$whereSql = !empty($whereClauses) ? ('WHERE ' . implode(' AND ', $whereClauses)) : '';

// Contagem total com os filtros ativos
$stmtCount = $cx->prepare("SELECT COUNT(*) as total FROM reservas_pendentes $whereSql");
if (!empty($whereParams)) {
    $stmtCount->bind_param($whereTypes, ...$whereParams);
}
$stmtCount->execute();
$totalRegistros = (int)$stmtCount->get_result()->fetch_assoc()['total'];
$stmtCount->close();

$totalPaginas = max(1, (int)ceil($totalRegistros / $porPagina));
if ($pagina > $totalPaginas) {
    $pagina = $totalPaginas;
    $offset = ($pagina - 1) * $porPagina;
}

// ---------------- TOP 10 CIDADES (PIZZA) ----------------
$sqlCidades = "SELECT COALESCE(NULLIF(TRIM(cidade), ''), 'Sem cidade') AS cidade_grp,
                      COUNT(*) AS total
               FROM reservas_pendentes
               $whereSql
               GROUP BY cidade_grp
               ORDER BY total DESC, cidade_grp ASC
               LIMIT 10";

$stmtPizza = $cx->prepare($sqlCidades);
if (!empty($whereParams)) {
    $stmtPizza->bind_param($whereTypes, ...$whereParams);
}
$stmtPizza->execute();
$resPizza = $stmtPizza->get_result();

$pizzaLabels = [];
$pizzaValores = [];
while ($pRow = $resPizza->fetch_assoc()) {
    $pizzaLabels[] = $pRow['cidade_grp'];
    $pizzaValores[] = (int)$pRow['total'];
}
$stmtPizza->close();

// ---------------- ESTADOS PARA O MAPA DO BRASIL ----------------
$ufsValidas = [
    'AC','AL','AP','AM','BA','CE','DF','ES','GO','MA','MT','MS','MG',
    'PA','PB','PR','PE','PI','RJ','RN','RS','RO','RR','SC','SP','SE','TO'
];

$mapaNomesParaUf = [
    'ACRE' => 'AC',
    'ALAGOAS' => 'AL',
    'AMAPA' => 'AP',
    'AMAZONAS' => 'AM',
    'BAHIA' => 'BA',
    'CEARA' => 'CE',
    'DISTRITO FEDERAL' => 'DF',
    'ESPIRITO SANTO' => 'ES',
    'GOIAS' => 'GO',
    'MARANHAO' => 'MA',
    'MATO GROSSO' => 'MT',
    'MATO GROSSO DO SUL' => 'MS',
    'MINAS GERAIS' => 'MG',
    'PARA' => 'PA',
    'PARAIBA' => 'PB',
    'PARANA' => 'PR',
    'PERNAMBUCO' => 'PE',
    'PIAUI' => 'PI',
    'RIO DE JANEIRO' => 'RJ',
    'RIO GRANDE DO NORTE' => 'RN',
    'RIO GRANDE DO SUL' => 'RS',
    'RONDONIA' => 'RO',
    'RORAIMA' => 'RR',
    'SANTA CATARINA' => 'SC',
    'SAO PAULO' => 'SP',
    'SERGIPE' => 'SE',
    'TOCANTINS' => 'TO',
];

function normalizarUf(?string $valor, array $ufsValidas, array $mapaNomesParaUf): string {
    $limpo = trim((string)$valor);
    if ($limpo === '') {
        return '';
    }

    $semAcento = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $limpo);
    $base = strtoupper(trim($semAcento !== false ? $semAcento : $limpo));
    $base = preg_replace('/\s+/', ' ', $base);

    if (preg_match('/^(?:BR-)?([A-Z]{2})(?:\b|\s*-)/', $base, $m)) {
        if (in_array($m[1], $ufsValidas, true)) {
            return $m[1];
        }
    }

    if (in_array($base, $ufsValidas, true)) {
        return $base;
    }

    if (isset($mapaNomesParaUf[$base])) {
        return $mapaNomesParaUf[$base];
    }

    return $base;
}

$sqlEstados = "SELECT estado AS uf_raw,
                      COUNT(*) AS total
               FROM reservas_pendentes
               $whereSql
               GROUP BY uf_raw
               ORDER BY total DESC, uf_raw ASC";

$stmtEst = $cx->prepare($sqlEstados);
if (!empty($whereParams)) {
    $stmtEst->bind_param($whereTypes, ...$whereParams);
}
$stmtEst->execute();
$resEst = $stmtEst->get_result();

$totaisPorUf = array_fill_keys($ufsValidas, 0);
$agrupadoEstados = [];
$maxEstado = 0;

while ($eRow = $resEst->fetch_assoc()) {
    $ufNorm = normalizarUf($eRow['uf_raw'] ?? '', $ufsValidas, $mapaNomesParaUf);
    if ($ufNorm === '') {
        continue;
    }
    $qtd = (int)$eRow['total'];
    $agrupadoEstados[$ufNorm] = ($agrupadoEstados[$ufNorm] ?? 0) + $qtd;

    if (isset($totaisPorUf[$ufNorm])) {
        $totaisPorUf[$ufNorm] += $qtd;
    }
}
$stmtEst->close();

arsort($agrupadoEstados);
$estadosLista = [];
foreach ($agrupadoEstados as $ufKey => $qtdTotal) {
    $estadosLista[] = ['uf' => $ufKey, 'total' => $qtdTotal];
    if (isset($totaisPorUf[$ufKey]) && $qtdTotal > $maxEstado) {
        $maxEstado = $qtdTotal;
    }
}

function corEstadoMapa(int $qtd, int $max): string {
    if ($qtd <= 0 || $max <= 0) {
        return '#e9ecef';
    }
    $ratio = $qtd / $max;
    if ($ratio >= 0.66) return '#0d6efd';
    if ($ratio >= 0.33) return '#6ea8fe';
    return '#cfe2ff';
}

// Busca os registros paginados
$sqlData = "SELECT * FROM reservas_pendentes $whereSql ORDER BY data_pedido DESC LIMIT ?, ?";
$stmt = $cx->prepare($sqlData);
$dataParams = array_merge($whereParams, [$offset, $porPagina]);
$dataTypes = $whereTypes . 'ii';
$stmt->bind_param($dataTypes, ...$dataParams);
$stmt->execute();
$result = $stmt->get_result();

function urlPagina(int $numPag, array $cidadesSel, array $estadosSel, string $buscaTxt, ?int $idFiltro): string {
    $q = ['pagina' => $numPag];
    if ($idFiltro !== null) {
        $q['id'] = $idFiltro;
    }
    if (!empty($cidadesSel)) {
        $q['cidade'] = $cidadesSel;
    }
    if (!empty($estadosSel)) {
        $q['estado'] = $estadosSel;
    }
    if ($buscaTxt !== '') {
        $q['busca_cidade'] = $buscaTxt;
    }
    return '?' . http_build_query($q);
}
?>
<!doctype html>
<html lang="pt-br">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Reservas Pendentes</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
  <style>
    body { background-color: #f4f6f9; }
    .card-painel { border: none; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,.05); }
    .table thead th { white-space: nowrap; font-size: .85rem; }
    .table tbody td { font-size: .9rem; vertical-align: middle; }
    .cidades-box { max-height: 140px; overflow-y: auto; border: 1px solid #dee2e6; border-radius: 8px; padding: 8px 12px; background: #fff; }
    .mapa-uf-box { cursor: pointer; transition: opacity .12s ease; }
    .mapa-uf-box:hover { opacity: .88; }
    .mapa-uf-box:hover rect { stroke: #212529; stroke-width: 2; }
    .mapa-uf-label { pointer-events: none; font-size: 11px; font-weight: 700; fill: #212529; }
    .mapa-uf-qtd { pointer-events: none; font-size: 10px; font-weight: 700; fill: #212529; }
  </style>
</head>
<body class="py-4">
<div class="container-fluid px-lg-4">

  <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
      <h1 class="h4 mb-0 fw-bold">Reservas Pendentes</h1>
      <small class="text-muted">Atualização automática a cada 60s · <?= $totalRegistros ?> registro(s) encontrado(s)</small>
    </div>
    <div class="d-flex align-items-center gap-2">
      <div class="form-check form-switch m-0">
        <input class="form-check-input" type="checkbox" id="autoRefreshSwitch" checked>
        <label class="form-check-label small" for="autoRefreshSwitch">Auto-atualizar (60s)</label>
      </div>
      <a href="<?= htmlspecialchars($_SERVER['PHP_SELF']) ?>" class="btn btn-outline-secondary btn-sm">Limpar filtros</a>
      <a href="<?= htmlspecialchars($_SERVER['PHP_SELF']) ?>?logout=1" class="btn btn-outline-danger btn-sm">Sair</a>
    </div>
  </div>

  <?php if (isset($_GET['msg']) && $_GET['msg'] === 'salvo'): ?>
    <div class="alert alert-success alert-dismissible fade show py-2" role="alert">
      Status da reserva atualizado com sucesso.
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>
    </div>
  <?php endif; ?>

  <div class="card card-painel mb-4" id="registros-reservas">
    <div class="card-header bg-white">
      <h2 class="h5 mb-0">Solicitações registradas (<?= $totalRegistros ?>)</h2>
    </div>
    <div class="card-body p-0">
      <div class="table-responsive">
        <table class="table table-hover table-striped text-center mb-0">
          <thead class="table-dark">
            <tr>
              <th>ID</th>
              <th>Serviço</th>
              <th>Cidade / UF</th>
              <th>Preço/dia</th>
              <th>Período</th>
              <th>Telefone</th>
              <th>Data do pedido</th>
              <th>Status</th>
              <th style="min-width: 260px;">Ações</th>
            </tr>
          </thead>
          <tbody>
            <?php if ($result->num_rows === 0): ?>
              <tr>
                <td colspan="9" class="py-4 text-muted">Nenhuma solicitação encontrada.</td>
              </tr>
            <?php else: ?>
              <?php while ($row = $result->fetch_assoc()):
                $stCode = (int)$row['status'];
                $stInfo = $labelsStatus[$stCode] ?? [$stCode . ' - Outro', 'secondary'];
                $dataFmt = '-';
                if (!empty($row['data_pedido'])) {
                    try {
                        $dt = new DateTime($row['data_pedido'], new DateTimeZone('UTC'));
                        $dt->setTimezone(new DateTimeZone('-04:00'));
                        $dataFmt = $dt->format('d/m/Y H:i');
                    } catch (Throwable $e) {
                        $dataFmt = htmlspecialchars($row['data_pedido']);
                    }
                }
              ?>
                <tr>
                  <td class="fw-semibold">#<?= (int)$row['id'] ?></td>
                  <td class="text-start">
                    <div class="fw-semibold"><?= htmlspecialchars($row['nome_barco']) ?></div>
                    <small class="text-muted">ID do serviço: <?= (int)$row['barco_id'] ?></small>
                  </td>
                  <td>
                    <?= htmlspecialchars($row['cidade']) ?>
                    <?php if (!empty($row['estado'])): ?>
                      <span class="text-muted">/ <?= htmlspecialchars($row['estado']) ?></span>
                    <?php endif; ?>
                  </td>
                  <td class="fw-semibold text-nowrap">R$ <?= number_format((float)$row['preco'], 2, ',', '.') ?></td>
                  <td class="text-nowrap small">
                    <div>Entrada: <?= htmlspecialchars($row['checkin']) ?></div>
                    <div>Saída: <?= htmlspecialchars($row['checkout']) ?></div>
                  </td>
                  <td class="text-nowrap"><?= htmlspecialchars($row['telefone']) ?></td>
                  <td class="text-nowrap small"><?= htmlspecialchars($dataFmt) ?></td>
                  <td><span class="badge bg-<?= $stInfo[1] ?>"><?= htmlspecialchars($stInfo[0]) ?></span></td>
                  <td>
                    <?php if ($stCode !== 13): ?>
                      <div class="d-flex flex-column gap-1">
                        <form method="post" class="d-flex gap-1">
                          <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                          <select name="status_select" class="form-select form-select-sm" aria-label="Selecionar status">
                            <?php foreach ($labelsStatus as $val => $meta): ?>
                              <option value="<?= $val ?>" <?= $stCode === $val ? 'selected' : '' ?>>
                                <?= htmlspecialchars($meta[0]) ?>
                              </option>
                            <?php endforeach; ?>
                          </select>
                          <button type="submit" class="btn btn-sm btn-primary text-nowrap">Salvar</button>
                        </form>
                        <form method="post" class="d-grid">
                          <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                          <input type="hidden" name="acao" value="nv2">
                          <button type="submit" class="btn btn-sm btn-outline-success">Enviar para NV2 (13)</button>
                        </form>
                      </div>
                    <?php else: ?>
                      <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1">
                        Concluído (NV2)
                      </span>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endwhile; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <?php if ($filtroId === null && $totalPaginas > 1): ?>
    <nav aria-label="Paginação de reservas" class="mt-3 mb-4">
      <div class="d-flex justify-content-center align-items-center gap-2 flex-wrap">
        <a href="<?= htmlspecialchars(urlPagina(max(1, $pagina - 1), $cidadesSelecionadas, $estadosSelecionados, $buscaCidadeTexto, $filtroId)) ?>"
           class="btn btn-outline-secondary btn-sm <?= $pagina <= 1 ? 'disabled' : '' ?>">Anterior</a>
        <select onchange="if(this.value) window.location.href=this.value;" class="form-select form-select-sm w-auto" aria-label="Ir para página">
          <?php for ($i = 1; $i <= $totalPaginas; $i++): ?>
            <option value="<?= htmlspecialchars(urlPagina($i, $cidadesSelecionadas, $estadosSelecionados, $buscaCidadeTexto, $filtroId)) ?>" <?= $i === $pagina ? 'selected' : '' ?>>
              Página <?= $i ?> de <?= $totalPaginas ?>
            </option>
          <?php endfor; ?>
        </select>
        <a href="<?= htmlspecialchars(urlPagina(min($totalPaginas, $pagina + 1), $cidadesSelecionadas, $estadosSelecionados, $buscaCidadeTexto, $filtroId)) ?>"
           class="btn btn-outline-secondary btn-sm <?= $pagina >= $totalPaginas ? 'disabled' : '' ?>">Próxima</a>
      </div>
    </nav>
  <?php endif; ?>

  <!-- FILTROS -->
  <div class="card card-painel mb-4">
    <div class="card-body">
      <form method="get" action="" class="row g-3 align-items-end">
        <div class="col-md-5">
          <div class="d-flex justify-content-between align-items-center mb-1">
            <label for="buscaCidadeInput" class="form-label fw-semibold small mb-0">Filtrar por Cidade (Texto ou Seleção)</label>
            <small class="text-muted" style="font-size: 0.75rem;">Digitar filtra a lista e a busca</small>
          </div>

          <input type="text"
                 name="busca_cidade"
                 id="buscaCidadeInput"
                 value="<?= htmlspecialchars($buscaCidadeTexto) ?>"
                 placeholder="Digite o nome da cidade..."
                 class="form-control form-control-sm mb-2">

          <div class="cidades-box" id="listaCidadesContainer">
            <?php if (empty($listaCidades)): ?>
              <span class="text-muted small">Nenhuma cidade disponível</span>
            <?php else: ?>
              <div class="row row-cols-2 row-cols-sm-3 g-1">
                <?php foreach ($listaCidades as $cid):
                  $checked = in_array($cid, $cidadesSelecionadas, true) ? 'checked' : '';
                  $inputId = 'cid_' . md5($cid);
                ?>
                  <div class="col item-cidade" data-nome="<?= htmlspecialchars($cid, ENT_QUOTES, 'UTF-8') ?>">
                    <div class="form-check">
                      <input class="form-check-input" type="checkbox" name="cidade[]" value="<?= htmlspecialchars($cid) ?>" id="<?= $inputId ?>" <?= $checked ?>>
                      <label class="form-check-label small" for="<?= $inputId ?>"><?= htmlspecialchars($cid) ?></label>
                    </div>
                  </div>
                <?php endforeach; ?>
              </div>
              <div id="nenhumaCidadeMsg" class="text-muted small text-center py-2 d-none">
                Nenhuma cidade na lista corresponde ao texto digitado.
              </div>
            <?php endif; ?>
          </div>
        </div>

        <div class="col-md-4">
          <label class="form-label fw-semibold small mb-1">Estados</label>
          <div class="cidades-box">
            <?php if (empty($listaEstadosFiltro)): ?>
              <span class="text-muted small">Nenhum estado disponível</span>
            <?php else: ?>
              <div class="row row-cols-2 g-1">
                <?php foreach ($listaEstadosFiltro as $estadoFiltro):
                  $estadoChecked = in_array($estadoFiltro, $estadosSelecionados, true) ? 'checked' : '';
                  $estadoInputId = 'estado_' . md5($estadoFiltro);
                ?>
                  <div class="col">
                    <div class="form-check">
                      <input class="form-check-input" type="checkbox" name="estado[]" value="<?= htmlspecialchars($estadoFiltro, ENT_QUOTES, 'UTF-8') ?>" id="<?= $estadoInputId ?>" <?= $estadoChecked ?>>
                      <label class="form-check-label small" for="<?= $estadoInputId ?>"><?= htmlspecialchars($estadoFiltro, ENT_QUOTES, 'UTF-8') ?></label>
                    </div>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>
        </div>

        <div class="col-md-3">
          <label for="filtroId" class="form-label fw-semibold small mb-1">Filtrar por ID da Reserva</label>
          <input type="number" min="1" name="id" id="filtroId" value="<?= $filtroId !== null ? $filtroId : '' ?>" placeholder="Ex.: 104" class="form-control">
        </div>

        <div class="col-12 d-grid">
          <button type="submit" class="btn btn-primary">Aplicar filtros</button>
        </div>
      </form>
    </div>
  </div>

  <details class="mb-4">
    <summary class="btn btn-outline-primary mb-3">Mostrar gráficos e mapa</summary>
    <!-- TOP 10 CIDADES (PIZZA) + MAPA DO BRASIL POR ESTADO -->
  <div class="row g-4 mb-4">
    <!-- Pizza: Top 10 Cidades -->
    <div class="col-lg-6">
      <div class="card card-painel h-100">
        <div class="card-body">
          <div class="d-flex justify-content-between align-items-center mb-2">
            <h2 class="h6 fw-bold mb-0">Top 10 Cidades</h2>
            <small class="text-muted">Quantidade ao lado e nas fatias</small>
          </div>
          <?php if (empty($pizzaValores)): ?>
            <p class="text-muted small text-center my-5">Sem dados de cidades para exibir.</p>
          <?php else: ?>
            <div style="height: 340px; position: relative;">
              <canvas id="graficoCidadesPizza"></canvas>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <!-- Mapa do Brasil por Estado -->
    <div class="col-lg-6">
      <div class="card card-painel h-100">
        <div class="card-body">
          <div class="d-flex justify-content-between align-items-center mb-2">
            <h2 class="h6 fw-bold mb-0">Mapa do Brasil — Reservas por Estado</h2>
            <small id="infoEstadoHover" class="text-primary fw-semibold">Passe o mouse em um estado</small>
          </div>

          <div class="row align-items-center g-2">
            <div class="col-md-8">
              <?php
              $posicoesUf = [
                // Norte
                'RR' => [145, 25],  'AP' => [235, 45],  'AM' => [70, 95],   'PA' => [185, 105],
                'AC' => [25, 155],  'RO' => [85, 165],  'TO' => [235, 165],
                // Nordeste
                'MA' => [275, 105], 'PI' => [315, 125], 'CE' => [355, 105], 'RN' => [392, 115],
                'PB' => [392, 138], 'PE' => [385, 160], 'AL' => [392, 182], 'SE' => [382, 200],
                'BA' => [320, 195],
                // Centro-Oeste
                'MT' => [165, 185], 'GO' => [235, 225], 'DF' => [268, 215], 'MS' => [170, 265],
                // Sudeste
                'MG' => [285, 245], 'ES' => [348, 255], 'RJ' => [328, 288], 'SP' => [245, 285],
                // Sul
                'PR' => [225, 322], 'SC' => [238, 355], 'RS' => [212, 392],
              ];
              ?>
              <svg viewBox="0 0 430 435" class="w-100" style="max-height: 330px;" role="img" aria-label="Mapa do Brasil por estado">
                <?php foreach ($posicoesUf as $ufCode => [$cxPos, $cyPos]):
                  $qtdUf = (int)($totaisPorUf[$ufCode] ?? 0);
                  $fillCor = corEstadoMapa($qtdUf, $maxEstado);
                ?>
                  <g class="mapa-uf-box" data-uf="<?= $ufCode ?>" data-qtd="<?= $qtdUf ?>">
                    <rect x="<?= $cxPos - 18 ?>" y="<?= $cyPos - 14 ?>" width="36" height="28" rx="6"
                          fill="<?= $fillCor ?>" stroke="#6c757d" stroke-width="1.2" />
                    <text x="<?= $cxPos ?>" y="<?= $cyPos - 1 ?>" text-anchor="middle" class="mapa-uf-label"><?= $ufCode ?></text>
                    <text x="<?= $cxPos ?>" y="<?= $cyPos + 11 ?>" text-anchor="middle" class="mapa-uf-qtd"><?= $qtdUf ?></text>
                  </g>
                <?php endforeach; ?>
              </svg>
            </div>

            <div class="col-md-4">
              <div class="border rounded p-2 bg-light" style="max-height: 320px; overflow-y: auto;">
                <div class="small fw-semibold text-muted mb-1">Estados com reservas</div>
                <?php if (empty($estadosLista)): ?>
                  <div class="small text-muted">Nenhuma UF registrada.</div>
                <?php else: ?>
                  <ul class="list-unstyled mb-0 small">
                    <?php foreach ($estadosLista as $estItem): ?>
                      <li class="d-flex justify-content-between py-1 border-bottom">
                        <span class="fw-semibold"><?= htmlspecialchars($estItem['uf']) ?></span>
                        <span class="badge bg-primary rounded-pill"><?= (int)$estItem['total'] ?></span>
                      </li>
                    <?php endforeach; ?>
                  </ul>
                <?php endif; ?>
              </div>
            </div>
          </div>

        </div>
      </div>
    </div>
  </div>
  </details>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
  (function () {
    // Controle de Auto-Refresh
    const sw = document.getElementById('autoRefreshSwitch');
    let timer = setInterval(() => {
      if (sw && sw.checked) window.location.reload();
    }, 60000);

    if (sw) {
      sw.addEventListener('change', () => {
        clearInterval(timer);
        if (sw.checked) {
          timer = setInterval(() => {
            if (sw.checked) window.location.reload();
          }, 60000);
        }
      });
    }

    // Filtro de texto em tempo real para a lista de checkboxes
    const inputBusca = document.getElementById('buscaCidadeInput');
    const itensCidade = document.querySelectorAll('.item-cidade');
    const msgVazio = document.getElementById('nenhumaCidadeMsg');

    function filtrarCheckboxes() {
      if (!inputBusca || itensCidade.length === 0) return;
      const termo = inputBusca.value.toLowerCase().trim();
      let visiveis = 0;

      itensCidade.forEach(item => {
        const nomeCidade = (item.getAttribute('data-nome') || '').toLowerCase();
        if (nomeCidade.includes(termo)) {
          item.classList.remove('d-none');
          visiveis++;
        } else {
          item.classList.add('d-none');
        }
      });

      if (msgVazio) {
        if (visiveis === 0) {
          msgVazio.classList.remove('d-none');
        } else {
          msgVazio.classList.add('d-none');
        }
      }
    }

    if (inputBusca) {
      inputBusca.addEventListener('input', filtrarCheckboxes);
      filtrarCheckboxes();
    }

    // 1) GRÁFICO DE PIZZA: TOP 10 CIDADES COM NÚMEROS AO LADO E NAS FATIAS
    const pizzaLabels = <?= json_encode($pizzaLabels, JSON_UNESCAPED_UNICODE) ?>;
    const pizzaValores = <?= json_encode($pizzaValores, JSON_NUMERIC_CHECK) ?>;
    const canvasPizza = document.getElementById('graficoCidadesPizza');

    if (canvasPizza && pizzaValores.length > 0) {
      const coresBase = [
        '#0d6efd', '#198754', '#ffc107', '#dc3545', '#6f42c1',
        '#0dcaf0', '#fd7e14', '#20c997', '#6610f2', '#d63384'
      ];
      const cores = pizzaLabels.map((_, idx) => coresBase[idx % coresBase.length]);
      const somaTop10 = pizzaValores.reduce((acc, v) => acc + v, 0);

      const pluginNumerosNasFatias = {
        id: 'pluginNumerosNasFatias',
        afterDatasetsDraw(chart) {
          const { ctx } = chart;
          const dataset = chart.data.datasets[0];
          const meta = chart.getDatasetMeta(0);

          ctx.save();
          ctx.font = 'bold 12px sans-serif';
          ctx.fillStyle = '#ffffff';
          ctx.textAlign = 'center';
          ctx.textBaseline = 'middle';

          meta.data.forEach((arc, index) => {
            const valor = dataset.data[index] ?? 0;
            if (valor <= 0) return;

            const anguloMedio = (arc.startAngle + arc.endAngle) / 2;
            const raioTexto = (arc.innerRadius + arc.outerRadius) / 2;
            const x = arc.x + Math.cos(anguloMedio) * raioTexto;
            const y = arc.y + Math.sin(anguloMedio) * raioTexto;

            if (arc.endAngle - arc.startAngle > 0.22) {
              ctx.shadowColor = 'rgba(0, 0, 0, 0.5)';
              ctx.shadowBlur = 3;
              ctx.fillText(String(valor), x, y);
              ctx.shadowBlur = 0;
            }
          });

          ctx.restore();
        }
      };

      new Chart(canvasPizza, {
        type: 'pie',
        data: {
          labels: pizzaLabels,
          datasets: [{
            data: pizzaValores,
            backgroundColor: cores,
            borderWidth: 1
          }]
        },
        plugins: [pluginNumerosNasFatias],
        options: {
          responsive: true,
          maintainAspectRatio: false,
          plugins: {
            legend: {
              position: 'right',
              labels: {
                boxWidth: 14,
                padding: 10,
                font: { size: 12 },
                generateLabels(chart) {
                  const labels = chart.data.labels || [];
                  const ds = chart.data.datasets[0] || { data: [], backgroundColor: [] };
                  return labels.map((lbl, idx) => {
                    const qtd = ds.data[idx] ?? 0;
                    const bg = Array.isArray(ds.backgroundColor) ? ds.backgroundColor[idx] : ds.backgroundColor;
                    return {
                      text: `${lbl} (${qtd})`,
                      fillStyle: bg,
                      strokeStyle: bg,
                      lineWidth: 1,
                      hidden: !chart.getDataVisibility(idx),
                      index: idx
                    };
                  });
                }
              },
              onClick(e, legendItem, legend) {
                legend.chart.toggleDataVisibility(legendItem.index);
                legend.chart.update();
              }
            },
            tooltip: {
              callbacks: {
                label: function(ctx) {
                  const val = ctx.parsed || 0;
                  const pct = somaTop10 > 0 ? ((val / somaTop10) * 100).toFixed(1) : '0.0';
                  return `${ctx.label}: ${val} (${pct}% do Top 10)`;
                }
              }
            }
          }
        }
      });
    }

    // 2) INTERATIVIDADE DO MAPA DO BRASIL POR ESTADO
    const infoHover = document.getElementById('infoEstadoHover');
    document.querySelectorAll('.mapa-uf-box').forEach(el => {
      el.addEventListener('mouseenter', () => {
        const uf = el.getAttribute('data-uf');
        const qtd = el.getAttribute('data-qtd');
        if (infoHover) {
          infoHover.textContent = `${uf}: ${qtd} reserva(s)`;
        }
      });
      el.addEventListener('mouseleave', () => {
        if (infoHover) {
          infoHover.textContent = 'Passe o mouse em um estado';
        }
      });
    });
  })();
</script>
</body>
</html>
