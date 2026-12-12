<?php
error_reporting(E_ERROR | E_PARSE);
ini_set('display_errors', 1);
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

date_default_timezone_set("America/Cuiaba");

// Conexão com o banco
$cx = new mysqli("127.0.0.1", "usernamedb", "passworddb!", "dbname");
if ($cx->connect_error) {
    die("Erro na conexão: " . $cx->connect_error);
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

<link rel="canonical" href="https://www.127.0.0.1/consertos">
<link rel="icon" href="favico.ico" type="image/x-icon">

<meta property="og:title" content="Conserto de Chuveiro, Ar Condicionado, Geladeira, e Máquina de Lavar | FarolQR">
<meta property="og:description" content="Serviços elétricos especializados em todo Brasil. Conserto de chuveiro, ar condicionado, geladeira, e máquina de lavar com qualidade e confiança.">
<meta property="og:image" content="https://127.0.0.1/logoc1.png">
<meta property="og:url" content="https://www.127.0.0.1">
<meta property="og:type" content="product">
<meta property="og:locale" content="pt_BR">
<meta property="og:site_name" content="127.0.0.1">

<script type="application/ld+json">
{
  "@context": "https://schema.org/",
  "@type": "Service",
  "name": "Conserto de Chuveiro, Ar Condicionado e Máquina de Lavar",
  "image": "https://127.0.0.1/logoc1.png",
  "description": "Serviços elétricos especializados em conserto de chuveiro elétrico, ar condicionado e máquina de lavar em todo o Brasil.",
  "provider": {
    "@type": "Organization",
    "name": "FarolQR",
    "url": "https://www.127.0.0.1"
  },
  "areaServed": {
    "@type": "Country",
    "name": "Brasil"
  },
  "offers": {
    "@type": "Offer",
    "priceCurrency": "BRL",
    "availability": "https://schema.org/InStock",
    "url": "https://www.127.0.0.1"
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
<div style="position: fixed; bottom: 20px; right: 20px; z-index: 19990000; width: 180px; background: white; padding: 10px; border-radius: 12px; border: 1px solid #059669; box-shadow: 0 4px 10px rgba(0,0,0,0.15); text-align: center; font-size: 12px;">
  <p style="font-weight: bold; color: #1e3a8a; margin: 0 0 5px 0;">Algum outro equipamento?</p>
  <a href="https://api.whatsapp.com/send?phone=5555996129682" target="_blank" style="color: #059669; font-weight: bold; text-decoration: none; display: block;">
    (55) 9 9612-9682
  </a>
</div>


</header>


<center>
<!-- Botão de Cadastro -->
 
</div>
<!DOCTYPE html>

<body class="font-sans bg-gray-50 text-gray-800">


 
<style>
/* IDENTIDADE VISUAL FAROLQR */
* {
    box-sizing: border-box;
}
body{
    background-image:url('https://127.0.0.1/logoc1.png');
    background-size:cover;
    background-position:center;
    background-repeat:no-repeat;
    background-attachment:fixed;
}

body {
    font-family: 'Montserrat', sans-serif;
    background-color: #09090b;
    color: #ffffff;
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
    color: #ffffff;
    margin-bottom: 10px;
}

.farol-header p {
    color: #d4d4d8;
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
    background: #000000;
    color: #ffffff;
    border: 2px solid #059669;
    padding: 12px 25px;
    border-radius: 8px;
    text-decoration: none;
    font-weight: 700;
    transition: .2s ease;
}

.farol-botoes a:hover {
    background: #059669;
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
    background: #18181b;
    border: 2px solid #059669;
    border-radius: 12px;
    box-shadow: 0 8px 24px rgba(0,0,0,.6);
}

.farol-form .campo {
    display: flex;
    flex-direction: column;
    width: 100%;
}

.farol-form label {
    color: #ffffff;
    font-weight: 600;
    margin-bottom: 7px;
}

.farol-form input,
.farol-form select {
    width: 100%;
    padding: 11px;
    background: #000000;
    color: #ffffff;
    border: 2px solid #059669;
    border-radius: 6px;
    outline: none;
}

.farol-form input::placeholder {
    color: #9ca3af;
}

.farol-form input:focus,
.farol-form select:focus {
    border-color: #10b981;
    box-shadow: 0 0 8px rgba(5,150,105,.4);
}

.farol-form button {
    background: #000000;
    color: #ffffff;
    border: 2px solid #059669;
    padding: 12px 25px;
    border-radius: 6px;
    font-weight: 700;
    cursor: pointer;
    transition: .2s ease;
}

.farol-form button:hover {
    background: #059669;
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
    background: #18181b !important;
    color: #ffffff !important;
    border: 2px solid #059669 !important;
    border-radius: 12px;
    padding: 16px;
    text-align: left;
    box-shadow: 0 8px 24px rgba(0,0,0,.6);
    transition: .2s ease;
}

.product-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 12px 28px rgba(5,150,105,.25);
}

.product-card h3 {
    color: #ffffff !important;
    font-size: 1.2rem;
    font-weight: 700;
}

.product-card p,
.product-card label {
    color: #f4f4f5 !important;
}

.product-card img {
    width: 100%;
    height: auto;
    max-height: 220px;
    object-fit: cover;
    border-radius: 8px;
    border: 2px solid #059669;
    margin-bottom: 12px;
}

/* BOTÕES DOS CARDS */
.search-btn {
    display: inline-block;
    width: 100%;
    background: #000000 !important;
    color: #ffffff !important;
    border: 2px solid #059669 !important;
    padding: 10px 18px;
    border-radius: 6px;
    cursor: pointer;
    font-size: 14px;
    font-weight: 600;
    margin-top: 8px;
    transition: .2s ease;
}

.search-btn:hover {
    background: #059669 !important;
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
    background: #18181b;
    color: #ffffff;
    border: 1px solid #059669;
    border-radius: 5px;
    text-decoration: none;
}

.pagination a:hover,
.pagination a.active {
    background: #059669;
    color: #ffffff;
}

.pagination select {
    background: #000000;
    color: #ffffff;
    border: 2px solid #059669;
    border-radius: 5px;
    padding: 8px;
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

        <a href="https://127.0.0.1/site/bits.php">
            Contratação
        </a>

        <a href="https://127.0.0.1/trabalhadores/view.php">
            Painel Administrativo
        </a>

        <a href="https://127.0.0.1/trabalhadores/index.php">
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

<section class="bg-emerald-600 text-white text-center p-10">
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
require 'phpmailer/src/Exception.php';
require 'phpmailer/src/PHPMailer.php';
require 'phpmailer/src/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Se o cliente enviou telefone, salva e redireciona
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
        VALUES (?, ?, ?, ?, ?, ?, ?, 'pendente', ?, ?, ?)");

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
        $mensagem = "Reserva do barco: $nomeBarco (ID $barcoId) | Cidade: $cidade | Estado: $estado | Checkin: $checkin | Checkout: $checkout | Preço/dia: R$ "
                  . number_format($preco, 2, ',', '.')
                  . " | Telefone cliente: $telefoneCliente | Telefone dono: $telefoneDono | Publicado por: $usernameDono";
        $mensagemEncoded = urlencode($mensagem);

        // 📧 Envia e-mail com PHPMailer
        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host       = 'smtp.hostinger.com';
            $mail->SMTPAuth   = true;
            $mail->Username   = 'tr1@127.0.0.1';
            $mail->Password   = 'Meta6595869!';
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port       = 587;

            $mail->setFrom('tr1@127.0.0.1', "Conserto Eletrico");
            $mail->addAddress('carlitopautz@live.com', 'Carlito Pautz'); 
            $mail->addCC('tr1@127.0.0.1');

            $mail->isHTML(true);
            $mail->Subject = "Nova trabalho eletrico - 127.0.0.1 $nomeBarco";
            $mail->Body    = nl2br($mensagem);
            $mail->AltBody = $mensagem;

            $mail->send();
        } catch (Exception $e) {
            echo "<p style='color:red'>Erro ao enviar e-mail: {$mail->ErrorInfo}</p>";
        }

        // ✅ Redireciona para WhatsApp do dono
        echo "<script>window.location.href = 'https://api.whatsapp.com/send?phone={$telefoneDono}&text={$mensagemEncoded}';</script>";
        exit;
    } else {
        echo "<p style='color:red'>Erro ao salvar reserva: " . htmlspecialchars($stmt->error) . "</p>";
    }
}

}

// Exibição dos barcos
if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $imagePath = "https://127.0.0.1/site3/cadastro_produto/" . htmlspecialchars($row["imagem"]);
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
            const link = 'https://127.0.0.1/?id=' + id;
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
        src="https://127.0.0.1/trabalhadores/index.php"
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
<footer style="text-align:center; padding:10px; background-color:#f1f1f1;">
    <p>
        Desenvolvido por
        <a href="https://www.hostinger.com/br?REFERRALCODE=OFECARLITXGU"
           target="_blank"
           rel="noopener noreferrer"
           style="text-decoration:none; color:#000;">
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
