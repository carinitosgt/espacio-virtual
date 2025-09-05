<?php /* incluir al inicio de cada página con: require 'layout.php'; */ ?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <title><?= h($title ?? 'Tienda') ?></title>
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>.img-thumb{width:64px;height:64px;object-fit:cover;border:1px solid #ddd;border-radius:8px}</style>
</head>
<body class="bg-light">
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
  <div class="container">
    <a class="navbar-brand" href="stock.php">Tienda</a>
    <div class="navbar-nav">
      <a class="nav-link" href="productos.php">Productos</a>
      <a class="nav-link" href="ingreso.php">Ingresos</a>
      <a class="nav-link" href="egreso.php">Egresos</a>
      <a class="nav-link" href="stock.php">Stock</a>
      <a class="nav-link" href="clientes.php">Clientes</a>
      <a class="nav-link" href="creditos.php">Créditos</a>
      <a class="nav-link" href="kardex.php">Kardex</a>
      <a class="nav-link" href="categorias.php">Categorias</a>


    </div>
  </div>
</nav>
<div class="container py-4">
<?php if (!empty($_GET['ok'])): ?>
  <div class="alert alert-success"><?= h($_GET['ok']) ?></div>
<?php endif; ?>
<?php if (!empty($error ?? '')): ?>
  <div class="alert alert-danger"><?= h($error) ?></div>
<?php endif; ?>
</div>
</body>
</html>
