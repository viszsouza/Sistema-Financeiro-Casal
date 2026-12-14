-- Fase 5: histórico de contribuições das metas e vínculo do pagamento de dívida com o lançamento
CREATE TABLE goal_contributions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  account_id BIGINT UNSIGNED NOT NULL,
  goal_id BIGINT UNSIGNED NOT NULL,
  amount BIGINT NOT NULL,                       -- positivo = guardou; negativo = retirou
  date DATE NOT NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_gc (account_id, goal_id, date),
  CONSTRAINT fk_gc_account FOREIGN KEY (account_id) REFERENCES accounts(id) ON DELETE CASCADE,
  CONSTRAINT fk_gc_goal FOREIGN KEY (goal_id) REFERENCES goals(id) ON DELETE CASCADE
) ENGINE=InnoDB;
ALTER TABLE debt_payments ADD COLUMN transaction_id BIGINT UNSIGNED NULL AFTER paid_at;
