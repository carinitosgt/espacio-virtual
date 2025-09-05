<?php
require __DIR__.'/config.php';
$title='Créditos por cliente';
$error='';

$cliente_id = isset($_GET['cliente_id']) ? (int)$_GET['cliente_id'] : 0;
$export = $_GET['export'] ?? ''; // '', 'csv', 'print'

$clientes = db()->query("SELECT id,nombre FROM clientes ORDER BY nombre")->fetchAll();

if($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['accion']??'')==='abonar'){
  try{
    $mov_id = (int)$_POST['movimiento_id'];
    $monto  = (float)$_POST['monto'];
    $nota   = trim($_POST['nota']??'');
    $fecha  = $_POST['fecha'] ?? date('Y-m-d');
    registrarAbono($mov_id,$monto,$nota,$fecha);
    header("Location: creditos.php?cliente_id=".$cliente_id."&ok=Abono registrado"); exit;
  }catch(Throwable $e){ $error=$e->getMessage(); }
}

$rows = [];
$total_cliente = 0.00;
$cli = null;
if ($cliente_id>0){
  $st = db()->prepare("SELECT * FROM clientes WHERE id=?"); $st->execute([$cliente_id]); $cli = $st->fetch();
  $st = db()->prepare(
    "SELECT m.*, p.nombre AS prod, p.codigo
     FROM movimientos m
     JOIN productos p ON p.id=m.producto_id
     WHERE m.tipo='EGRESO' AND m.forma_pago='CREDITO' AND m.cliente_id=? AND COALESCE(m.saldo_venta,0)>0
     ORDER BY m.id ASC"
  );
  $st->execute([$cliente_id]);
  $rows = $st->fetchAll();
  foreach($rows as $r){ $total_cliente += (float)$r['saldo_venta']; }
}

/* Export CSV */
if ($export==='csv' && $cli){
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename=creditos_'.$cli['id'].'.csv');
  $out=fopen('php://output','w');
  fputcsv($out, ['Cliente', $cli['nombre']]);
  fputcsv($out, ['Fecha','Producto','Cant.','Precio Unit','Total Venta','Saldo Pendiente','Factura']);
  foreach($rows as $r){
    fputcsv($out, [
      $r['creado_en'], $r['prod'].' ('.$r['codigo'].')', $r['cantidad'],
      number_format((float)$r['precio_unit_venta'],2,'.',''),
      number_format((float)$r['total_venta'],2,'.',''),
      number_format((float)$r['saldo_venta'],2,'.',''),
      trim(($r['factura_tipo'].' '.$r['factura_numero']))
    ]);
  }
  fputcsv($out, ['','','','','TOTAL', number_format($total_cliente,2,'.',''), '']);
  exit;
}

/* Vista impresión simple */
if ($export==='print' && $cli){
  ?><!doctype html>
  <html lang="es"><head>
    <meta charset="utf-8"><title>Créditos – <?= h($cli['nombre']) ?></title>
    <style>
      body{font-family:Arial,Helvetica,sans-serif;font-size:12px}
      table{width:100%;border-collapse:collapse}
      th,td{border:1px solid #999;padding:4px}
      th{background:#eee}
      .right{text-align:right}
      @media print { .noprint{display:none} }
    </style>
  </head><body>
  <div class="noprint" style="margin:8px 0"><button onclick="window.print()">Imprimir</button></div>
  <h3>Créditos – <?= h($cli['nombre']) ?></h3>
  <table>
    <thead><tr>
      <th>Fecha</th><th>Producto</th><th>Cant.</th><th>Precio Unit</th>
      <th>Total Venta</th><th>Saldo Pendiente</th><th>Factura</th>
    </tr></thead><tbody>
    <?php foreach($rows as $r): ?>
      <tr>
        <td><?= h($r['creado_en']) ?></td>
        <td><?= h($r['prod'].' ('.$r['codigo'].')') ?></td>
        <td class="right"><?= (int)$r['cantidad'] ?></td>
        <td class="right"><?= number_format((float)$r['precio_unit_venta'],2) ?></td>
        <td class="right"><?= number_format((float)$r['total_venta'],2) ?></td>
        <td class="right"><?= number_format((float)$r['saldo_venta'],2) ?></td>
        <td><?= h(trim(($r['factura_tipo'].' '.$r['factura_numero']))) ?></td>
      </tr>
    <?php endforeach; ?>
    <tr><td colspan="4" class="right"><strong>TOTAL</strong></td>
        <td class="right"><strong><?= number_format($total_cliente,2) ?></strong></td>
        <td colspan="2"></td></tr>
    </tbody>
  </table>
  </body></html><?php
  exit;
}

$title='Créditos por cliente'; ob_start(); require __DIR__.'/layout.php';
?>
<h1 class="mb-3">Créditos por cliente</h1>

<form class="row g-3 mb-3" method="get">
  <div class="col-md-6">
    <label class="form-label">Cliente</label>
    <select name="cliente_id" class="form-select" required>
      <option value="">Seleccione…</option>
      <?php foreach($clientes as $c): ?>
        <option value="<?= $c['id'] ?>" <?= $cliente_id===$c['id']?'selected':'' ?>><?= h($c['nombre']) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="col-md-6 d-flex align-items-end gap-2">
    <button class="btn btn-primary">Ver</button>
    <?php if($cli): ?>
      <a class="btn btn-outline-success" href="creditos.php?cliente_id=<?= $cliente_id ?>&export=csv">Exportar CSV</a>
      <a class="btn btn-outline-dark" href="creditos.php?cliente_id=<?= $cliente_id ?>&export=print" target="_blank">Imprimir</a>
    <?php endif; ?>
  </div>
</form>

<?php if($cli): ?>
  <div class="card mb-3">
    <div class="card-body">
      <strong>Cliente:</strong> <?= h($cli['nombre']) ?> |
      <strong>Total pendiente:</strong> Q <?= number_format($total_cliente,2) ?>
    </div>
  </div>

  <div class="table-responsive">
    <table class="table table-sm align-middle">
      <thead class="table-light"><tr>
        <th>Fecha</th><th>Producto</th><th class="text-end">Cant.</th>
        <th class="text-end">P.Unit</th><th class="text-end">Total</th>
        <th class="text-end">Saldo</th><th>Factura</th><th>Abonar</th>
      </tr></thead>
      <tbody>
      <?php foreach($rows as $r): ?>
        <tr>
          <td><?= h($r['creado_en']) ?></td>
          <td><?= h($r['prod'].' ('.$r['codigo'].')') ?></td>
          <td class="text-end"><?= (int)$r['cantidad'] ?></td>
          <td class="text-end"><?= number_format((float)$r['precio_unit_venta'],2) ?></td>
          <td class="text-end"><?= number_format((float)$r['total_venta'],2) ?></td>
          <td class="text-end"><?= number_format((float)$r['saldo_venta'],2) ?></td>
          <td><?= h(trim(($r['factura_tipo'].' '.$r['factura_numero']))) ?></td>
          <td>
            <form method="post" class="d-flex gap-1">
              <input type="hidden" name="accion" value="abonar">
              <input type="hidden" name="movimiento_id" value="<?= $r['id'] ?>">
              <input type="date" name="fecha" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>" style="width: 135px;">
              <input type="number" step="0.01" min="0.01" max="<?= (float)$r['saldo_venta'] ?>" name="monto" class="form-control form-control-sm" placeholder="Q" required style="width: 110px;">
              <input type="text" name="nota" class="form-control form-control-sm" placeholder="Nota" style="width: 160px;">
              <button class="btn btn-sm btn-success">Abonar</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>

