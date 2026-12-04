---
title: Do cliente à encomenda
description: "Registe um cliente, crie o produto e faça a primeira encomenda, num só percurso."
modulo: Loja
acesso: publico
actualizado: 2026-12-04
formato: aula
video: encomendas/primeira-encomenda.mp4
duracao: "1:09"
screens: [demo.shop.orders.create]
record:
  # 1. O cliente
  - open: /shop/customers
  - click: { button: Criar customer }
  - type: { target: demo.shop.customers.form.name, text: Carlos Mabunda }
  - type: { target: demo.shop.customers.form.email, text: carlos.mabunda@example.com }
  - click: { button: Criar }
  - wait: 1
  # 2. O produto
  - open: /shop/products
  - click: { button: Criar product }
  - type: { target: demo.shop.products.form.name, text: Capulana Tchova }
  - type: { target: demo.shop.products.form.price, text: "850" }
  - type: { target: demo.shop.products.form.old_price, text: "990" }
  - type: { target: demo.shop.products.form.cost, text: "500" }
  - type: { target: demo.shop.products.form.sku, text: TCH-0001 }
  - type: { target: demo.shop.products.form.barcode, text: "9780000000017" }
  - type: { target: demo.shop.products.form.qty, text: "40" }
  - type: { target: demo.shop.products.form.security_stock, text: "5" }
  - click: { selector: '[data-help="demo.shop.products.form.productCategories"] .fi-select-input-btn' }
  - type: { target: demo.shop.products.form.productCategories, text: aut illo }
  - click: { selector: '[data-help="demo.shop.products.form.productCategories"] .fi-select-input-option:has-text("aut illo amet")' }
  - click: { button: Criar }
  - wait: 1
  # 3. A encomenda
  - open: /shop/orders
  - click: { button: Criar order }
  - click: { selector: '[data-help="demo.shop.orders.form.customer_id"] .fi-select-input-btn' }
  - type: { target: demo.shop.orders.form.customer_id, text: Carlos }
  - click: { selector: '[data-help="demo.shop.orders.form.customer_id"] .fi-select-input-option:has-text("Carlos Mabunda")' }
  - click: { selector: '[data-help="demo.shop.orders.form.status"] label:has-text("New")' }
  - click: { selector: '[data-help="demo.shop.orders.form.currency"] .fi-select-input-btn' }
  - type: { target: demo.shop.orders.form.currency, text: Eur }
  - click: { selector: '[data-help="demo.shop.orders.form.currency"] .fi-select-input-option >> nth=0' }
  - type: { target: demo.shop.orders.form.street, text: Av. Julius Nyerere 1234 }
  - type: { target: demo.shop.orders.form.city, text: Maputo }
  - click: { button: Próximo }
  - click: { selector: '[data-help="demo.shop.orders.form.product_id"] .fi-select-input-btn' }
  - type: { target: demo.shop.orders.form.product_id, text: Capulana }
  - click: { selector: '[data-help="demo.shop.orders.form.product_id"] .fi-select-input-option:has-text("Capulana Tchova")' }
  - click: { button: Criar }
  - wait: 2
---

## Passo a passo

1. Em **Clientes**, crie o cliente com o nome e o correio electrónico.
2. Em **Produtos**, crie o produto com o preço, o código (SKU), o stock e a categoria.
3. Em **Encomendas**, clique em **Criar order**, escolha o cliente, o estado e a moeda, escreva a morada e
   clique em **Próximo**.
4. Escolha o produto e clique em **Criar**. A encomenda fica na lista com o estado **New**.
