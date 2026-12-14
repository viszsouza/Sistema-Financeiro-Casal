-- Fase 2: impede gerar duas vezes a mesma ocorrência de uma recorrência
ALTER TABLE transactions ADD UNIQUE KEY uq_tx_recurring (recurring_id, date);
