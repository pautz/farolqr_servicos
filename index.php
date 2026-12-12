<?php
error_reporting(E_ERROR | E_PARSE);
ini_set('display_errors', 1);

date_default_timezone_set("America/Cuiaba");

if (!extension_loaded('mysqli')) {
    http_response_code(500);
    exit('A extensão mysqli do PHP não está habilitada. Habilite-a para acessar a página.');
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
    exit('Não foi possível conectar ao banco. Confira as variáveis DB_HOST, DB_USER, DB_PASSWORD e DB_NAME e importe create_tables.sql.');
}
if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') {
    header("Strict-Transport-Security: max-age=31536000; includeSubDomains; preload");
}

// Funções slug
function unslugify($text) {
    $text = str_replace('-', ' ', $text);
    return ucwords($text);
}
function slugify($text) {
    $text = iconv('UTF-8', 'ASCII//TRANSLIT', $text);
    $text = strtolower(trim($text));
    $text = preg_replace('/[^a-z0-9]+/', '-', $text);
    return trim($text, '-');
}
// Buscar cidades distintas
$resCidades = $cx->query("SELECT DISTINCT cidade FROM barcos ORDER BY cidade ASC");

// Buscar estados distintos
$resEstados = $cx->query("SELECT DISTINCT estado FROM barcos ORDER BY estado ASC");

// Variáveis de pesquisa
$cidade    = $_GET['cidade'] ?? '';
$search_nome = $_GET['nome'] ?? '';
$estado    = $_GET['estado'] ?? '';
$descricao = $_GET['descricao'] ?? '';
$checkin   = $_GET['checkin'] ?? '';
$checkout  = $_GET['checkout'] ?? '';
$precomax  = $_GET['preco_max'] ?? '';
$id        = $_GET['id'] ?? '';

if (!empty($cidade)) $cidade = unslugify($cidade);
if (!empty($estado)) $estado = unslugify($estado);

// Array de condições
$where = [];
$where[] = "b.aprovacao = 1";

if (!empty($precomax)) {
    $where[] = "b.preco <= " . (float)$precomax;
}
if (!empty($search_nome)) {
    $search_nome = $cx->real_escape_string($search_nome);
    $where[] = "b.nome LIKE '%$search_nome%'";
}
if (!empty($cidade)) {
    $cidade = $cx->real_escape_string($cidade);
    $where[] = "b.cidade LIKE '%$cidade%'";
}
if (!empty($estado)) {
    $estado = $cx->real_escape_string($estado);
    $where[] = "b.estado LIKE '%$estado%'";
}
if (!empty($descricao)) {
    $descricao = $cx->real_escape_string($descricao);
    $where[] = "b.descricao LIKE '%$descricao%'";
}
if (!empty($id)) {
    $id = intval($id);
    $where[] = "b.id = $id";
}
if (!empty($checkin) && !empty($checkout)) {
    if ($checkin > $checkout) {
        die("Erro: a data de check-in não pode ser maior que a de check-out.");
    }
    $checkin  = $cx->real_escape_string($checkin);
    $checkout = $cx->real_escape_string($checkout);
    $where[] = "b.id NOT IN (
        SELECT barco_id FROM reservas_barcos 
        WHERE data_reserva BETWEEN '$checkin' AND '$checkout'
    )";
}

$searchQuery = "WHERE " . implode(" AND ", $where);

// Paginação
$limite = 30;
$pagina = isset($_GET['pagina']) ? max(1, (int)$_GET['pagina']) : 1;
$offset = ($pagina - 1) * $limite;

// Consulta principal com JOIN na tabela de interesse
// Consulta principal: primeiro 1 de cada estilo (rn = 1) ordenado por interesse DESC, depois os demais (rn > 1) por interesse DESC
$sql = "WITH base AS (
            SELECT b.id, b.nome, b.preco, b.cidade, b.estado, b.descricao,
                   (SELECT imagem FROM imagens_barco WHERE barco_id = b.id LIMIT 1) AS imagem,
                   COALESCE(SUM(di.quantidade), 0) + 1 AS interesse
            FROM barcos b
            LEFT JOIN demonstracao_interesse di ON di.barco_id = b.id
            $searchQuery
            GROUP BY b.id, b.nome, b.preco, b.cidade, b.estado, b.descricao
        ),
        ranked AS (
            SELECT *,
                   ROW_NUMBER() OVER (PARTITION BY TRIM(LOWER(nome)) ORDER BY interesse DESC, id ASC) AS rn
            FROM base
        )
        SELECT *
        FROM ranked
        ORDER BY rn ASC, interesse DESC, id ASC
        LIMIT $limite OFFSET $offset";

$result = $cx->query($sql);

// Total de registros (sem duplicados)
$sqlTotal = "SELECT COUNT(DISTINCT b.id) AS total 
             FROM barcos b 
             LEFT JOIN demonstracao_interesse di ON di.barco_id = b.id 
             $searchQuery";
$totalResult = $cx->query($sqlTotal);
$totalRow = $totalResult->fetch_assoc();
$total = (int)$totalRow['total'];
$totalPaginas = max(1, (int)ceil($total / $limite));

// 🚀 Cadastro de interesse
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['barco_id'])) {
    $barcoId = (int)$_POST['barco_id'];

    // Incrementa interesse
    $stmtInteresse = $cx->prepare("
        INSERT INTO demonstracao_interesse (barco_id, quantidade)
        VALUES (?, 1)
        ON DUPLICATE KEY UPDATE quantidade = quantidade + 1
    ");
    $stmtInteresse->bind_param("i", $barcoId);
    $stmtInteresse->execute();
    $stmtInteresse->close();
}

?>


<!DOCTYPE html>
<html lang="pt-BR">
<head>
   <meta charset="utf-8">
<title>Conserto de Chuveiro, Ar Condicionado, Geladeira e Máquina de Lavar em Todo Brasil | FarolQR</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="description" content="FarolQR — Serviços elétricos especializados em conserto de chuveiro elétrico, ar condicionado, geladeira, e máquina de lavar em todo o Brasil. Atendimento rápido e confiável.">
<meta name="author" content="Carlito Veeck Pautz Júnior">
<meta name="keywords" content="conserto de chuveiro elétrico Brasil, manutenção de ar condicionado Brasil, conserto de máquina de lavar Brasil, conserto de geladeira Brasil, serviços elétricos FarolQR">

<link rel="canonical" href="https://shiny-capybara-6rwwwxp7p5jc4pwp-8000.app.github.dev/">
<link rel="icon" href="favico.ico" type="image/x-icon">

<meta property="og:title" content="Conserto de Chuveiro, Ar Condicionado, Geladeira, e Máquina de Lavar | FarolQR">
<meta property="og:description" content="Serviços elétricos especializados em todo Brasil. Conserto de chuveiro, ar condicionado, geladeira, e máquina de lavar com qualidade e confiança.">
<meta property="og:image" content="https://shiny-capybara-6rwwwxp7p5jc4pwp-8000.app.github.dev/logoc1.png">
<meta property="og:url" content="https://shiny-capybara-6rwwwxp7p5jc4pwp-8000.app.github.dev/">
<meta property="og:type" content="product">
<meta property="og:locale" content="pt_BR">
<meta property="og:site_name" content="FarolQR">

<script type="application/ld+json">
{
  "@context": "https://schema.org/",
  "@type": "Service",
  "name": "Conserto de Chuveiro, Ar Condicionado e Máquina de Lavar",
  "image": "https://shiny-capybara-6rwwwxp7p5jc4pwp-8000.app.github.dev/logoc1.png",
  "description": "Serviços elétricos especializados em conserto de chuveiro elétrico, ar condicionado e máquina de lavar em todo o Brasil.",
  "provider": {
    "@type": "Organization",
    "name": "FarolQR",
    "url": "https://shiny-capybara-6rwwwxp7p5jc4pwp-8000.app.github.dev/"
  },
  "areaServed": {
    "@type": "Country",
    "name": "Brasil"
  },
  "offers": {
    "@type": "Offer",
    "priceCurrency": "BRL",
    "availability": "https://schema.org/InStock",
    "url": "https://shiny-capybara-6rwwwxp7p5jc4pwp-8000.app.github.dev/"
  }
}
</script>


  <link rel="stylesheet" href="https://maxcdn.bootstrapcdn.com/bootstrap/3.4.0/css/bootstrap.min.css">
  <link href="https://fonts.googleapis.com/css?family=Montserrat:400,600&display=swap" rel="stylesheet">



<meta name="viewport" content="width=device-width, initial-scale=1.0">

</head>
<center>
<body>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js" integrity="sha384-FKyoEForCGlyvwx9Hj09JcYn3nv7wiPVlz7YYwJrWVcXK/BmnVDxM+D2scQbITxI" crossorigin="anonymous"></script>

      <script src="https://cdn.tailwindcss.com"></script>



<!-- Navbar -



<!-- Header -->
<div style="position: fixed; bottom: 20px; right: 20px; z-index: 19990000; width: 180px; background: #ffffff; padding: 10px; border-radius: 12px; border: 1px solid #047857; box-shadow: 0 4px 10px rgba(0,0,0,0.15); text-align: center; font-size: 12px;">
  <p style="font-weight: bold; color: #1e3a8a; margin: 0 0 5px 0;">Algum outro equipamento?</p>
  <a href="https://api.whatsapp.com/send?phone=5555996129682" target="_blank" style="color: #047857; font-weight: bold; text-decoration: none; display: block;">
    (55) 9 9612-9682
  </a>
</div>


</header>


<center>
<!-- Botão de Cadastro -->
 
</div>
<!DOCTYPE html>

<body>


 
<style>
/* IDENTIDADE VISUAL FAROLQR */
:root {
    color-scheme: dark;
    --page-bg: #08111f;
    --surface: #111c2f;
    --surface-input: #07111f;
    --text-primary: #f8fafc;
    --text-secondary: #cbd5e1;
    --text-placeholder: #94a3b8;
    --accent: #34d399;
    --accent-strong: #047857;
    --accent-hover: #065f46;
    --border: #475569;
    --focus: #6ee7b7;
}

* {
    box-sizing: border-box;
}

body {
    font-family: 'Montserrat', sans-serif;
    background:
        radial-gradient(ellipse at 15% 0%, rgba(16, 185, 129, 0.12), transparent 38%),
        linear-gradient(145deg, var(--page-bg), #0f172a 58%, #102a2a);
    background-attachment: fixed;
    color: var(--text-primary);
    line-height: 1.6;
    margin: 0;
}

/* CONTAINER PRINCIPAL */
.farol-container {
    width: 100%;
    padding: 25px 15px;
}

/* CABEÇALHO */
.farol-header {
    text-align: center;
    padding: 25px 15px;
}

.farol-header h1 {
    font-size: 3rem;
    font-weight: 800;
    color: var(--accent);
    margin-bottom: 10px;
}

.farol-header p {
    color: var(--text-secondary);
    font-size: 1.2rem;
}

/* BOTÕES */
.farol-botoes {
    display: flex;
    flex-wrap: wrap;
    justify-content: center;
    gap: 15px;
    margin: 25px auto;
}

.farol-botoes a {
    display: inline-block;
    background: var(--surface);
    color: var(--text-primary);
    border: 2px solid var(--accent);
    padding: 12px 25px;
    border-radius: 8px;
    text-decoration: none;
    font-weight: 700;
    transition: .2s ease;
}

.farol-botoes a:hover {
    background: var(--accent-strong);
    color: #ffffff;
    transform: scale(1.03);
}

/* FORMULÁRIO */
.farol-form {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 20px;
    width: 100%;
    max-width: 900px;
    margin: 30px auto;
    padding: 25px;
    background: var(--surface);
    border: 2px solid var(--accent);
    border-radius: 12px;
    box-shadow: 0 8px 24px rgba(0,0,0,.6);
}

.farol-form .campo {
    display: flex;
    flex-direction: column;
    width: 100%;
}

.farol-form label {
    color: var(--text-primary);
    font-weight: 600;
    margin-bottom: 7px;
}

.farol-form input,
.farol-form select {
    width: 100%;
    padding: 11px;
    background: var(--surface-input);
    color: var(--text-primary);
    border: 2px solid var(--border);
    border-radius: 6px;
    outline: none;
}

.farol-form input::placeholder {
    color: var(--text-placeholder);
}

.farol-form input:focus,
.farol-form select:focus {
    border-color: var(--focus);
    box-shadow: 0 0 0 3px rgba(110, 231, 183, 0.3);
}

.farol-form button {
    background: var(--accent-strong);
    color: #ffffff;
    border: 2px solid var(--accent);
    padding: 12px 25px;
    border-radius: 6px;
    font-weight: 700;
    cursor: pointer;
    transition: .2s ease;
}

.farol-form button:hover {
    background: var(--accent-hover);
    transform: scale(1.03);
}

.farol-form .botao-pesquisa {
    grid-column: 1 / -1;
    text-align: center;
}

/* CARDS */
.product-container {
    display: flex;
    flex-wrap: wrap;
    justify-content: center;
    gap: 20px;
    margin: 30px auto;
    padding: 20px;
}

.product-card {
    flex: 0 0 300px;
    max-width: 300px;
    background: var(--surface) !important;
    color: var(--text-primary) !important;
    border: 2px solid var(--accent) !important;
    border-radius: 12px;
    padding: 16px;
    text-align: left;
    box-shadow: 0 8px 24px rgba(0,0,0,.6);
    transition: .2s ease;
}

.product-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 12px 28px rgba(52, 211, 153, 0.2);
}

.product-card h3 {
    color: var(--text-primary) !important;
    font-size: 1.2rem;
    font-weight: 700;
}

.product-card p,
.product-card label {
    color: var(--text-secondary) !important;
}

.product-card img {
    width: 100%;
    height: auto;
    max-height: 220px;
    object-fit: cover;
    border-radius: 8px;
    border: 2px solid var(--accent);
    margin-bottom: 12px;
}

/* BOTÕES DOS CARDS */
.search-btn {
    display: inline-block;
    width: 100%;
    background: var(--accent-strong) !important;
    color: #ffffff !important;
    border: 2px solid var(--accent) !important;
    padding: 10px 18px;
    border-radius: 6px;
    cursor: pointer;
    font-size: 14px;
    font-weight: 600;
    margin-top: 8px;
    transition: .2s ease;
}

.search-btn:hover {
    background: var(--accent-hover) !important;
    transform: scale(1.03);
}

/* PAGINAÇÃO */
.pagination {
    text-align: center;
    margin: 25px 0;
}

.pagination a {
    display: inline-block;
    margin: 5px;
    padding: 8px 14px;
    background: var(--surface);
    color: var(--text-primary);
    border: 1px solid var(--border);
    border-radius: 5px;
    text-decoration: none;
}

.pagination a:hover,
.pagination a.active {
    background: var(--accent-strong);
    color: #ffffff;
}

.pagination select {
    background: var(--surface-input);
    color: var(--text-primary);
    border: 2px solid var(--border);
    border-radius: 5px;
    padding: 8px;
}

.brand-banner {
    background: var(--accent-strong);
    color: #ffffff;
    text-align: center;
    padding: 2.5rem 1.5rem;
}

.reservation-confirmation {
    flex: 1 0 100%;
    max-width: 900px;
    margin: 20px auto;
    padding: 20px;
    background: #ecfdf5;
    color: #064e3b;
    border: 2px solid var(--accent);
    border-radius: 12px;
}

.whatsapp-continue {
    display: inline-block;
    padding: 10px 16px;
    background: var(--accent-strong);
    color: #ffffff;
    border-radius: 6px;
    text-decoration: none;
}

.whatsapp-continue:hover {
    background: var(--accent-hover);
    color: #ffffff;
}

a:focus-visible,
button:focus-visible,
input:focus-visible,
select:focus-visible {
    outline: 3px solid var(--focus);
    outline-offset: 3px;
}
.iframe-container{
    width:100vw;
    margin-left:calc(50% - 50vw);
}

#iframeTrabalhadores{
    width:100%;
    border:none;
    display:block;
}

/* RESPONSIVIDADE */
@media (max-width: 768px) {
    .farol-form {
        grid-template-columns: 1fr;
    }

    .farol-header h1 {
        font-size: 2rem;
    }

    .farol-header p {
        font-size: 1rem;
    }

    .product-card {
        flex: 0 0 100%;
        max-width: 100%;
    }

    .farol-botoes {
        flex-direction: column;
        width: 100%;
        max-width: 350px;
    }

    .farol-botoes a {
        text-align: center;
    }
}
</style>

<div class="farol-container">

    <!-- CABEÇALHO -->
    <div class="farol-header">
        <h1>FarolQR</h1>
        <p>Serviços gerais, instalações elétricas e manutenção de eletrodomésticos.</p>
    </div>

    <!-- BOTÕES -->
    <div class="farol-botoes">

        <a href="https://shiny-capybara-6rwwwxp7p5jc4pwp-8000.app.github.dev/bits.php">
            Contratação
        </a>

        <a href="https://shiny-capybara-6rwwwxp7p5jc4pwp-8000.app.github.dev/trabalhadores/view.php">
            Painel Administrativo
        </a>

        <a href="https://shiny-capybara-6rwwwxp7p5jc4pwp-8000.app.github.dev/trabalhadores/index.php">
            Recrutamento
        </a>

    </div>

    <!-- FORMULÁRIO DE PESQUISA -->
    <form method="get" action="" class="farol-form">

        <!-- Título -->
        <div class="campo">
            <label>Título:</label>

            <select name="nome">
                <option value="">Selecione o tipo de serviço:</option>

                <?php
                $resNomes = $cx->query("SELECT DISTINCT nome FROM barcos ORDER BY nome ASC");

                while ($row = $resNomes->fetch_assoc()) {
                    $nome = htmlspecialchars($row['nome']);
                    $selected = ($search_nome === $row['nome']) ? 'selected' : '';

                    echo "<option value=\"$nome\" $selected>$nome</option>";
                }
                ?>
            </select>
        </div>

        <!-- Preço máximo -->
        <div class="campo">
            <label>Preço máximo:</label>

            <input type="number"
                   name="preco_max"
                   value="<?= htmlspecialchars($precomax) ?>"
                   placeholder="Ex: 500">
        </div>

        <!-- Cidade -->
        <div class="campo">
            <label>Cidade:</label>

            <input type="text"
                   name="cidade"
                   value="<?= htmlspecialchars($_GET['cidade'] ?? '') ?>"
                   placeholder="Ex: Palmeira das Missões, Primavera do Leste, Panambi...">
        </div>

        <!-- Condado -->
        <div class="campo">
            <label>Estados:</label>

            <select name="estado">
                <option value="">Todos os Estados</option>

                <?php
                while ($estadoRow = $resEstados->fetch_assoc()):
                    $estado = htmlspecialchars($estadoRow['estado']);
                    $selected = ($estado == $search_estado) ? 'selected' : '';
                ?>

                    <option value="<?= $estado ?>" <?= $selected ?>>
                        <?= $estado ?>
                    </option>

                <?php endwhile; ?>
            </select>
        </div>

        <!-- PESQUISAR -->
        <div class="botao-pesquisa">
            <button type="submit">
                Pesquisar
            </button>
        </div>

    </form>

</div>

</section>

<section class="brand-banner">
    <li>“Na FarolQR, clientes demonstram interesse em serviços e profissionais se cadastram para novas oportunidades. Simples, rápido e com muito estilo.”</li>
  </section>
  <!-- Benefícios -->
  

  <!-- Galeria -->
 
 

  <!-- Call to Action Final -->




</center>
    <?php
// Consulta distinta de cidades
$cidadesResult = $cx->query("SELECT DISTINCT cidade FROM barcos WHERE aprovacao = 1 ORDER BY cidade ASC");
$estadosResult = $cx->query("SELECT DISTINCT estado FROM barcos WHERE aprovacao = 1 ORDER BY estado ASC");

?>






<div class="product-container">
</header>

<?php
$reservaConfirmada = null;
$falhaEmail = false;

// Se o cliente enviou telefone, salva a solicitação
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['telefone'])) {
    $telefoneCliente = $cx->real_escape_string($_POST['telefone']);
    $barcoId         = isset($_POST['barco_id']) ? (int)$_POST['barco_id'] : 0;
    $nomeBarco       = $cx->real_escape_string($_POST['nome_barco']);
    $cidade          = $cx->real_escape_string($_POST['cidade']);
    $estado          = $cx->real_escape_string($_POST['estado']);
    $preco           = (float)$_POST['preco'];
    $usernameDono    = $cx->real_escape_string($_POST['username']);
    $checkin         = $cx->real_escape_string($_POST['checkin']);
    $checkout        = $cx->real_escape_string($_POST['checkout']);
    $telefoneDono    = $cx->real_escape_string($_POST['telefone_dono']); // número do dono

   if ($barcoId > 0) {
    $stmt = $cx->prepare("INSERT INTO reservas_pendentes 
        (barco_id, nome_barco, cidade, estado, preco, telefone, telefone_dono, status, username, checkin, checkout) 
        VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?)");

    $stmt->bind_param(
        "isssdsssss", 
        $barcoId, 
        $nomeBarco, 
        $cidade, 
        $estado, 
        $preco, 
        $telefoneCliente, 
        $telefoneDono, 
        $usernameDono, 
        $checkin, 
        $checkout
    );

    if ($stmt->execute()) {
        $reservaConfirmada = [
            'id' => $stmt->insert_id,
            'nome' => $nomeBarco,
            'cidade' => $cidade,
            'estado' => $estado,
            'checkin' => $checkin,
            'checkout' => $checkout,
            'preco' => $preco,
            'telefone' => $telefoneCliente
        ];
        $mensagem = "Reserva do barco: $nomeBarco (ID $barcoId) | Cidade: $cidade | Estado: $estado | Checkin: $checkin | Checkout: $checkout | Preço/dia: R$ "
                  . number_format($preco, 2, ',', '.')
                  . " | Telefone cliente: $telefoneCliente | Telefone dono: $telefoneDono | Publicado por: $usernameDono";

        $mailerFiles = [
            __DIR__ . '/phpmailer/src/Exception.php',
            __DIR__ . '/phpmailer/src/PHPMailer.php',
            __DIR__ . '/phpmailer/src/SMTP.php'
        ];
        if (count(array_filter($mailerFiles, 'is_file')) === count($mailerFiles)) {
            require_once $mailerFiles[0];
            require_once $mailerFiles[1];
            require_once $mailerFiles[2];

            $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
            try {
                $mail->isSMTP();
                $mail->Host       = 'smtp.hostinger.com';
                $mail->SMTPAuth   = true;
                $mail->Username   = 'tr1@127.0.0.1';
                $mail->Password   = 'Meta6595869!';
                $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
                $mail->Port       = 587;

                $mail->setFrom('tr1@127.0.0.1', "Conserto Eletrico");
                $mail->addAddress('carlitopautz@live.com', 'Carlito Pautz');
                $mail->addCC('tr1@127.0.0.1');

                $mail->isHTML(true);
                $mail->Subject = "Nova trabalho eletrico - 127.0.0.1 $nomeBarco";
                $mail->Body    = nl2br($mensagem);
                $mail->AltBody = $mensagem;

                $mail->send();
            } catch (\PHPMailer\PHPMailer\Exception $e) {
                $falhaEmail = true;
            }
        } else {
            $falhaEmail = true;
        }

        $whatsAppUrl = 'https://api.whatsapp.com/send?phone=' . rawurlencode($telefoneDono)
                     . '&text=' . rawurlencode($mensagem);
    } else {
        echo "<p style='color:red'>Erro ao salvar reserva: " . htmlspecialchars($stmt->error) . "</p>";
    }

}

}

if ($reservaConfirmada !== null):
?>
    <section class="reservation-confirmation" role="status">
        <h2>Solicitação registrada com sucesso!</h2>
        <p><strong>Número do registro:</strong> #<?= (int)$reservaConfirmada['id'] ?></p>
        <p><strong>Serviço:</strong> <?= htmlspecialchars($reservaConfirmada['nome'], ENT_QUOTES, 'UTF-8') ?></p>
        <p><strong>Cidade/estado:</strong> <?= htmlspecialchars($reservaConfirmada['cidade'], ENT_QUOTES, 'UTF-8') ?> - <?= htmlspecialchars($reservaConfirmada['estado'], ENT_QUOTES, 'UTF-8') ?></p>
        <p><strong>Período:</strong> <?= htmlspecialchars($reservaConfirmada['checkin'], ENT_QUOTES, 'UTF-8') ?> a <?= htmlspecialchars($reservaConfirmada['checkout'], ENT_QUOTES, 'UTF-8') ?></p>
        <p><strong>Preço por dia:</strong> R$ <?= number_format($reservaConfirmada['preco'], 2, ',', '.') ?></p>
        <p><strong>Telefone informado:</strong> <?= htmlspecialchars($reservaConfirmada['telefone'], ENT_QUOTES, 'UTF-8') ?></p>
        <p>O pedido está pendente de confirmação pelo profissional.</p>
        <?php if ($falhaEmail): ?>
            <p>O registro foi salvo, mas não foi possível enviar o e-mail de notificação.</p>
        <?php endif; ?>
        <a class="whatsapp-continue" href="<?= htmlspecialchars($whatsAppUrl, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer">
            Continuar pelo WhatsApp
        </a>
    </section>
<?php endif; ?>

<?php
// Exibição dos barcos
if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $imagePath = "https://shiny-capybara-6rwwwxp7p5jc4pwp-8000.app.github.dev/site3/cadastro_produto/" . htmlspecialchars($row["imagem"]);
        $barcoId   = (int)$row["id"];
        $preco     = (float)$row["preco"];

        // Busca username e telefone do dono corretamente
        $usernameDono = '';
        $telefoneDono = '';
        $stmtInfo = $cx->prepare("SELECT username, telefone_dono FROM barcos WHERE id = ?");
        $stmtInfo->bind_param("i", $barcoId);
        $stmtInfo->execute();
        $resInfo = $stmtInfo->get_result();
        if ($resInfo && $resInfo->num_rows > 0) {
            $info = $resInfo->fetch_assoc();
            $usernameDono = $info['username'];
            $telefoneDono = $info['telefone_dono'];
        }

        echo "<div class='product-card' data-id='" . $barcoId . "'>";
        echo "<img src='" . $imagePath . "' alt='Imagem do Barco' width='300px' height='300px'>";
        echo "<h3>" . htmlspecialchars($row["nome"]) . "</h3>";
        echo "<p><strong>ID:</strong> " . htmlspecialchars($row["id"]) . "</p>";
        echo "<p><strong>Preço:</strong> R$ " . number_format($row["preco"], 2, ',', '.') . "</p>";
        echo "<p><strong>Cidade:</strong> " . htmlspecialchars($row["cidade"]) . "</p>";
        echo "<p><strong>Estado:</strong> " . htmlspecialchars($row["estado"]) . "</p>";
        echo "<p><strong>Publicado por:</strong> " . htmlspecialchars($usernameDono) . "</p>";

        // Formulário de reserva
        echo "<form method='post' action='" . htmlspecialchars($_SERVER['PHP_SELF']) . "'>";
        echo "<input type='hidden' name='barco_id' value='" . $barcoId . "'>";
        echo "<input type='hidden' name='checkin' value='" . htmlspecialchars($_GET['checkin'] ?? '') . "'>";
        echo "<input type='hidden' name='checkout' value='" . htmlspecialchars($_GET['checkout'] ?? '') . "'>";
        echo "<input type='hidden' name='nome_barco' value='" . htmlspecialchars($row["nome"]) . "'>";
        echo "<input type='hidden' name='cidade' value='" . htmlspecialchars($row["cidade"]) . "'>";
        echo "<input type='hidden' name='estado' value='" . htmlspecialchars($row["estado"]) . "'>";
        echo "<input type='hidden' name='preco' value='" . $preco . "'>";
        echo "<input type='hidden' name='username' value='" . htmlspecialchars($usernameDono) . "'>";
        echo "<input type='hidden' name='telefone_dono' value='" . htmlspecialchars($telefoneDono) . "'>";
        echo "<p><strong>Interesses:</strong> " . (int)$row["interesse"] . "</p>";

        echo "<label for='telefone'><p>Digite seu telefone:</p></label><br>";
        echo "<input type='text' name='telefone' required placeholder='(xx) xxxxx-xxxx'><br><br>";

        echo "<button type='submit' class='search-btn'>Quero contratar este serviço</button>";
        echo "</form>";

        // Botão copiar link
        echo "<button class='search-btn' onclick='copyLink(" . $barcoId . ")'>Copiar Link</button>
        <script>
          function copyLink(id) {
            const link = 'https://shiny-capybara-6rwwwxp7p5jc4pwp-8000.app.github.dev/?id=' + id;
            navigator.clipboard.writeText(link).then(() => {
              alert('Link copiado: ' + link);
            }).catch(err => {
              console.error('Erro ao copiar: ', err);
            });
          }
        </script>";

        echo "</div>"; // fecha product-card
    }
} else {
    echo "<p>Nenhum barco disponível nesse período.</p>";
}

?>
</div>


<!-- Paginação Inteligente --><center
<!-- Paginação Inteligente -->
<div class="pagination">
    <?php if ($pagina > 1): ?>
        <a href="?pagina=1&nome=<?= urlencode($_GET['nome'] ?? '') ?>&preco_max=<?= urlencode($_GET['preco_max'] ?? '') ?>&cidade=<?= urlencode($_GET['cidade'] ?? '') ?>&estado=<?= urlencode($_GET['estado'] ?? '') ?>">&laquo; Primeira</a>
        <a href="?pagina=<?= $pagina - 1 ?>&nome=<?= urlencode($_GET['nome'] ?? '') ?>&preco_max=<?= urlencode($_GET['preco_max'] ?? '') ?>&cidade=<?= urlencode($_GET['cidade'] ?? '') ?>&estado=<?= urlencode($_GET['estado'] ?? '') ?>">&lsaquo; Anterior</a>
    <?php endif; ?>

    <form method="get" action="" style="display:inline;">
        <!-- Campos ocultos para manter filtros -->
        <input type="hidden" name="nome" value="<?= htmlspecialchars($_GET['nome'] ?? '') ?>">
        <input type="hidden" name="preco_max" value="<?= htmlspecialchars($_GET['preco_max'] ?? '') ?>">
        <input type="hidden" name="cidade" value="<?= htmlspecialchars($_GET['cidade'] ?? '') ?>">
        <input type="hidden" name="estado" value="<?= htmlspecialchars($_GET['estado'] ?? '') ?>">
        <input type="hidden" name="descricao" value="<?= htmlspecialchars($_GET['descricao'] ?? '') ?>">
        <input type="hidden" name="checkin" value="<?= htmlspecialchars($_GET['checkin'] ?? '') ?>">
        <input type="hidden" name="checkout" value="<?= htmlspecialchars($_GET['checkout'] ?? '') ?>">

        <select name="pagina" onchange="this.form.submit()">
            <?php for ($i = 1; $i <= $totalPaginas; $i++): ?>
                <option value="<?= $i ?>" <?= ($i == $pagina) ? 'selected' : '' ?>>
                    Página <?= $i ?>
                </option>
            <?php endfor; ?>
        </select>
    </form>

    <?php if ($pagina < $totalPaginas): ?>
        <a href="?pagina=<?= $pagina + 1 ?>&nome=<?= urlencode($_GET['nome'] ?? '') ?>&preco_max=<?= urlencode($_GET['preco_max'] ?? '') ?>&cidade=<?= urlencode($_GET['cidade'] ?? '') ?>&estado=<?= urlencode($_GET['estado'] ?? '') ?>">Próxima &rsaquo;</a>
        <a href="?pagina=<?= $totalPaginas ?>&nome=<?= urlencode($_GET['nome'] ?? '') ?>&preco_max=<?= urlencode($_GET['preco_max'] ?? '') ?>&cidade=<?= urlencode($_GET['cidade'] ?? '') ?>&estado=<?= urlencode($_GET['estado'] ?? '') ?>">Última &raquo;</a>
    <?php endif; ?>
</div>




<!-- Botão de acessibilidade VLibras -->
</head>


</p>


</center></footer>
<script src="https://ajax.googleapis.com/ajax/libs/jquery/3.4.1/jquery.min.js"></script>
<script src="https://maxcdn.bootstrapcdn.com/bootstrap/3.4.0/js/bootstrap.min.js"></script>

</body></center>
<center>
<div class="iframe-container">
    <iframe
        id="iframeTrabalhadores"
        src="https://shiny-capybara-6rwwwxp7p5jc4pwp-8000.app.github.dev/trabalhadores/index.php"
        scrolling="no">
    </iframe>
</div>

<script>
  // Ajusta altura do iframe ao conteúdo
  function ajustarAltura(iframe) {
    try {
      const doc = iframe.contentWindow.document;
      const altura = Math.max(
        doc.body.scrollHeight,
        doc.documentElement.scrollHeight
      );
      iframe.style.height = altura + 'px';
    } catch (e) {
      console.warn("Não foi possível ajustar altura do iframe:", e);
    }
  }

  const iframeTrabalhadores = document.getElementById('iframeTrabalhadores');
  iframeTrabalhadores.onload = () => ajustarAltura(iframeTrabalhadores);
</script>


  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

<style>
/* Espaço reservado no fim da página (faixa de 180px) */
.footer-banner-spacer {
  width: 100%;
  height: 180px !important;
  display: block;
  clear: both;
}

/* Faixa branca fixa de 180px na parte inferior */
#fixed-footer-banner {
  position: fixed !important;
  bottom: 0 !important;
  left: 0 !important;
  width: 100% !important;
  height: 180px !important;
  min-height: 180px !important;
  max-height: 180px !important;
  background-color: #ffffff !important;
  border-top: 1px solid #e0e0e0;
  box-shadow: 0 -2px 10px rgba(0, 0, 0, 0.08);
  z-index: 999999 !important;
  display: flex !important;
  align-items: center !important;
  justify-content: center !important;
  padding: 8px 40px !important;
  box-sizing: border-box !important;
  overflow: hidden !important;
}

/* Empilha o GIF em cima e o botão centralizado embaixo */
#fixed-footer-banner .banner-stack {
  display: flex !important;
  flex-direction: column !important;
  align-items: center !important;
  justify-content: center !important;
  gap: 6px !important;
}

#fixed-footer-banner .gif-link {
  display: flex !important;
  align-items: center !important;
  justify-content: center !important;
  text-decoration: none;
}

/* GIF ajustado para caber dentro da faixa de 180px junto com o botão */
#fixed-footer-banner img,
#fixed-footer-banner .banner-gif {
  height: 120px !important;
  min-height: 120px !important;
  max-height: 120px !important;
  width: auto !important;
  max-width: 90vw !important;
  object-fit: contain !important;
  display: block !important;
}

/* Botão "Acessar Produtos" centralizado abaixo do GIF */
#fixed-footer-banner .btn-economica {
  display: inline-flex !important;
  align-items: center;
  justify-content: center;
  flex-shrink: 0 !important;
  background-color: #0d6efd !important;
  color: #ffffff !important;
  text-decoration: none;
  font-family: Arial, sans-serif;
  font-size: 13px;
  font-weight: bold;
  padding: 6px 18px;
  border-radius: 6px;
  white-space: nowrap !important;
  box-shadow: 0 2px 6px rgba(0, 0, 0, 0.2);
  cursor: pointer;
}

#fixed-footer-banner .btn-economica:hover {
  background-color: #0b5ed7 !important;
}

/* Botão de fechar no canto direito */
#fixed-footer-banner .close-banner {
  position: absolute !important;
  top: 8px !important;
  right: 12px !important;
  background: rgba(0, 0, 0, 0.6);
  color: #ffffff;
  border: none;
  border-radius: 3px;
  font-size: 12px;
  line-height: 1;
  padding: 4px 7px;
  cursor: pointer;
}
</style>
<footer style="text-align:center; padding:10px; background-color:#111c2f; color:#f8fafc; border-top:1px solid #475569;">
    <p>
        Desenvolvido por
        <a href="https://www.hostinger.com/br?REFERRALCODE=OFECARLITXGU"
           target="_blank"
           rel="noopener noreferrer"
           style="text-decoration:none; color:#6ee7b7;">
            Carlito Veeck Pautz Júnior
        </a>
    </p>

    <p>
        Rua. Jabuticabeira, Nº 471<br>
        Primavera do Leste - MT<br>
        Brasil - CEP 78850-000<br>
        Tel: +55 55 99612-9682<br>
    </p>
</footer>
<!-- Espaçador que reserva o espaço no fim da página para o banner não tampar nada -->
<!-- Espaço reservado no fim da página para não cobrir o conteúdo -->

</html>
