# d3yii2/d3files: module facts

## Pitfalls
- `D3FilesWidget::run()` catches view errors, logs "D3FilesWidget:run Exception" and shows "Attachment error".
  A missing or broken widget view only appears in Sentry (IREKINI-4T/4V: `_checkbox-list-table.php` was a
  stub requiring a view that never existed; the invoice e-mail dialog lost its attachment list).
