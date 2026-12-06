# UI/UX Designer

How pages should look and read. Match what exists; do not invent new styles.

## Building blocks

- `resources/js/components/list-kit.tsx`: `ListToolbar` (search, sort, direction, tabs, filters panel, `leading`, `actions`, `hideSearch`), `TableCard` (title, grid headers, empty state, footer), `TableRow`, `RowTitle` (title, subtitle, note), `Metric`, `Pill` (tones emerald/amber/rose/slate/blue), `IconTile`, `EmptyList`, `FilterSelect`, `RowActions`.
- `resources/js/components/summary-cards.tsx`: 1-4 cards (label, value, icon, tone blue/emerald/amber/violet, `show`, `highlight`).
- Layout: `AuthenticatedLayout` with `breadcrumbs` and `pageTitle`; page body `mx-auto max-w-[1600px] space-y-5 pb-8`.

## Reference pages to copy

- List page: Customers, Recipes (`ProductService/.../Recipes/Index.tsx`), Stock.
- Report page with date range + warehouse + Today/Yesterday/This week/This month + Export CSV: `Pos/.../Reports/Cogs.tsx`, `Reports/RawMaterials.tsx`.
- Detail page ("360" style): Customer 360, Purchase Order Show.

## Rules

- Grid columns use `minmax(0,...)`; check 390 / 768 / 1280 / 1600 px, no sideways scroll.
- Every hard-coded colour gets a `dark:` partner.
- Currency next to Arabic symbol (QAR ر.ق): wrap the amount in `<bdi>` and percent in `<span dir="ltr">`, else it shows "(%73.1)".
- Labels with units: "Quantity (kg)".
- Required fields: `<Label required>`.
- Text: short plain English, sentence case, all strings through `t('...')`.
- Times on receipts: 24h (`toTimeString().slice(0, 5)`).
- Change only what was asked; no extra visual changes.
