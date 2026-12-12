CREATE DATABASE IF NOT EXISTS dbname
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE dbname;

-- 1. Tabela principal de serviços/itens (referenciada como `barcos` no PHP)
CREATE TABLE IF NOT EXISTS barcos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(255) NOT NULL,
    preco DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    cidade VARCHAR(120) NOT NULL,
    estado VARCHAR(60) NOT NULL,
    descricao TEXT NULL,
    username VARCHAR(100) NULL,
    telefone_dono VARCHAR(30) NULL,
    aprovacao TINYINT(1) NOT NULL DEFAULT 1,
    criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_filtro (aprovacao, cidade, estado, preco),
    INDEX idx_nome (nome)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Imagens vinculadas ao registro
CREATE TABLE IF NOT EXISTS imagens_barco (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    barco_id INT UNSIGNED NOT NULL,
    imagem VARCHAR(255) NOT NULL,
    criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_barco_id (barco_id),
    CONSTRAINT fk_imagens_barco
        FOREIGN KEY (barco_id) REFERENCES barcos(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Contador de demonstração de interesse
CREATE TABLE IF NOT EXISTS demonstracao_interesse (
    barco_id INT UNSIGNED NOT NULL PRIMARY KEY,
    quantidade INT UNSIGNED NOT NULL DEFAULT 1,
    atualizado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_interesse_barco
        FOREIGN KEY (barco_id) REFERENCES barcos(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Datas reservadas (usada no filtro de checkin / checkout)
CREATE TABLE IF NOT EXISTS reservas_barcos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    barco_id INT UNSIGNED NOT NULL,
    data_reserva DATE NOT NULL,
    INDEX idx_barco_data (barco_id, data_reserva),
    CONSTRAINT fk_reserva_data_barco
        FOREIGN KEY (barco_id) REFERENCES barcos(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Reservas / solicitações pendentes enviadas pelo formulário POST
CREATE TABLE IF NOT EXISTS reservas_pendentes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    barco_id INT UNSIGNED NOT NULL,
    nome_barco VARCHAR(255) NOT NULL,
    cidade VARCHAR(120) NOT NULL,
    estado VARCHAR(60) NOT NULL,
    preco DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    telefone VARCHAR(30) NOT NULL,
    telefone_dono VARCHAR(30) NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'pendente',
    username VARCHAR(100) NULL,
    checkin VARCHAR(30) NULL,
    checkout VARCHAR(30) NULL,
    criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_pendente_barco (barco_id),
    CONSTRAINT fk_pendente_barco
        FOREIGN KEY (barco_id) REFERENCES barcos(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ==========================================
-- REGISTRO DE EXEMPLO (seguro para reexecução)
-- ==========================================
INSERT INTO barcos (
    nome,
    preco,
    cidade,
    estado,
    descricao,
    username,
    telefone_dono,
    aprovacao
)
SELECT
    'Conserto de Chuveiro Elétrico',
    120.00,
    'Primavera do Leste',
    'MT',
    'Troca de resistência, verificação de disjuntor e teste de segurança elétrica.',
    'carlito_tec',
    '5555996129682',
    1
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1
    FROM barcos
    WHERE nome = 'Conserto de Chuveiro Elétrico'
      AND cidade = 'Primavera do Leste'
      AND estado = 'MT'
      AND username = 'carlito_tec'
);

SET @exemplo_barco_id := (
    SELECT id
    FROM barcos
    WHERE nome = 'Conserto de Chuveiro Elétrico'
      AND cidade = 'Primavera do Leste'
      AND estado = 'MT'
      AND username = 'carlito_tec'
    ORDER BY id
    LIMIT 1
);

INSERT INTO imagens_barco (barco_id, imagem)
SELECT @exemplo_barco_id, 'exemplo_chuveiro.jpg'
FROM DUAL
WHERE @exemplo_barco_id IS NOT NULL
  AND NOT EXISTS (
      SELECT 1
      FROM imagens_barco
      WHERE barco_id = @exemplo_barco_id
        AND imagem = 'exemplo_chuveiro.jpg'
  );

INSERT INTO demonstracao_interesse (barco_id, quantidade)
SELECT @exemplo_barco_id, 3
FROM DUAL
WHERE @exemplo_barco_id IS NOT NULL
ON DUPLICATE KEY UPDATE quantidade = GREATEST(quantidade, VALUES(quantidade));
