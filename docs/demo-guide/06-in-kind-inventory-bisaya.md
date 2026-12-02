# 6. In-Kind Inventory

## Tumong

Ang Inventory nag-track sa goods, quantities, categories, stock movements, ug donor source.

## Demo steps

1. Ipakita ang inventory list, categories, units, stock status, ug alerts.
2. I-open ang item ug ipakita ang current quantity ug movement history.
3. I-record ang safe stock adjustment kung authorized.
4. Ipasabot ang donor recommendation ug contribution source.
5. I-export o i-open ang inventory report.

## Isulti sa panel

“Ang quantity dili basta gi-overwrite. Ang adjustment mahimong movement nga naay reason ug actor, mao nga ma-explain ang current stock.”

## Database explanation

Ang `inventory_items` nag-store sa current stock. Ang `inventory_stock_movements` nag-store sa additions, releases, adjustments, quantity, reason, ug actor. Ang contribution items nag-link sa donated goods.
