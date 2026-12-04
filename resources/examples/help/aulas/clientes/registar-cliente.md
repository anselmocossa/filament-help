---
title: Registar um cliente
description: "Veja como criar um cliente novo, do botão ao aviso de confirmação."
modulo: Loja
acesso: publico
actualizado: 2026-12-04
formato: aula
video: clientes/registar-cliente.mp4
duracao: "0:15"
screens: [demo.shop.customers.create]
record:
  - open: /shop/customers
  - click: { button: Criar customer }
  - type: { target: demo.shop.customers.form.name, text: Ana Exemplo }
  - type: { target: demo.shop.customers.form.email, text: ana.exemplo@example.com }
  - type: { target: demo.shop.customers.form.phone, text: "+258 84 000 0001" }
  - click: { button: Criar }
  - wait: 2
---

## Passo a passo

1. No menu **Clientes**, clique em **Novo cliente**.
2. Preencha o **nome** e o **correio electrónico**.
3. Clique em **Criar**. O aviso de confirmação aparece no canto do ecrã.

Para saber mais: [Registar um cliente](../../clientes/registar-cliente.md).
