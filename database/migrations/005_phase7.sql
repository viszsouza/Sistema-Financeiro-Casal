-- Fase 7: permite apagar uma conta inteira (limpeza das demonstrações) sem violar a chave do cartão
ALTER TABLE installments DROP FOREIGN KEY fk_inst_card;
ALTER TABLE installments ADD CONSTRAINT fk_inst_card FOREIGN KEY (credit_card_id) REFERENCES credit_cards(id) ON DELETE SET NULL;
