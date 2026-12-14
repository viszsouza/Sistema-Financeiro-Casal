-- Fase 3: cartões, faturas e parcelamentos
ALTER TABLE transactions
  ADD COLUMN purchase_date DATE NULL AFTER date,                 -- data real da compra (a coluna date vira o vencimento da fatura)
  ADD COLUMN invoice_payment_id BIGINT UNSIGNED NULL AFTER investment_id,
  ADD KEY idx_tx_card (account_id, credit_card_id, date),
  ADD CONSTRAINT fk_tx_invpay FOREIGN KEY (invoice_payment_id) REFERENCES transactions(id) ON DELETE SET NULL;
