<?php
require __DIR__.'/config.php';
$title='Kárdex (PPM)';

// Parámetros
$producto_id = isset($_GET['producto_id']) ? (int)$_GET['producto_id'] : 0;

$export = $_GET['export'] ?? ''; // '' | 'csv' | 'pdf' | 'print'

$productos = db()->query("SELECT id, codigo, nombre FROM productos ORDER BY nombre")->fetchAll();

if ($producto_id > 0) {
  $st = db()->prepare("SELECT p.*, (p.stock * p.costo_promedio) AS valor_actual FROM productos p WHERE p.id=?");
  $st->execute([$producto_id]);
  $prod = $st->fetch();

  $mov = db()->prepare("SELECT * FROM movimientos WHERE producto_id=? ORDER BY id ASC");
  $mov->execute([$producto_id]);
  $rows = $mov->fetchAll();
} else {
  $prod = null; $rows = [];
}
if ($export === 'print' && $prod) {
  ?><!doctype html>
  <html lang="es"><head>
    <meta charset="utf-8"><title>Imprimir Kárdex</title>
    <style>
      body{font-family:Arial,Helvetica,sans-serif;font-size:12px}
      h3{margin:0 0 10px 0}
      table{width:100%;border-collapse:collapse}
      th,td{border:1px solid #999;padding:4px}
      th{text-align:left;background:#eee}
      .right{text-align:right}
      @media print { .noprint{display:none} }
    </style>
  </head><body>
  <div class="noprint" style="margin:8px 0"><button onclick="window.print()">Imprimir</button></div>
  <h3>Kárdex – <?= h($prod['codigo'].' '.$prod['nombre']) ?></h3>
  <table>
    <thead><tr>
      <th>Fecha</th><th>Tipo</th><th>Doc</th><th>Número</th>
      <th>Entrada</th><th>Salida</th><th>Saldo</th>
      <th>Costo Unit</th><th>Total Costo</th><th>Saldo Valor</th>
    </tr></thead><tbody>
    <?php foreach ($rows as $r):
      $entrada = $r['tipo']==='INGRESO' ? (int)$r['cantidad'] : '';
      $salida  = $r['tipo']==='EGRESO'  ? (int)$r['cantidad'] : '';
    ?>
      <tr>
        <td><?= h($r['creado_en']) ?></td>
        <td><?= h($r['tipo']) ?></td>
        <td><?= h($r['factura_tipo']) ?></td>
        <td><?= h($r['factura_numero']) ?></td>
        <td class="right"><?= $entrada ?></td>
        <td class="right"><?= $salida ?></td>
        <td class="right"><?= (int)$r['saldo_cant'] ?></td>
        <td class="right"><?= number_format((float)$r['costo_unit'],4) ?></td>
        <td class="right"><?= number_format((float)$r['total_costo'],2) ?></td>
        <td class="right"><?= number_format((float)$r['saldo_valor'],2) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </body></html><?php
  exit;
}

// ---------- Export: CSV ----------
if ($export === 'csv' && $prod) {
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename=kardex_'.$prod['codigo'].'.csv');
  $out = fopen('php://output', 'w');
  fputcsv($out, ['Kárdex – '.$prod['codigo'].' '.$prod['nombre']]);
  fputcsv($out, ['Fecha','Tipo','Doc','Número','Entrada','Salida','Saldo','Costo Unit','Total Costo','Saldo Valor']);
  foreach ($rows as $r) {
    $entrada = $r['tipo']==='INGRESO' ? $r['cantidad'] : 0;
    $salida  = $r['tipo']==='EGRESO'  ? $r['cantidad'] : 0;
    fputcsv($out, [
      $r['creado_en'], $r['tipo'], $r['factura_tipo'], $r['factura_numero'],
      $entrada, $salida, $r['saldo_cant'],
      number_format((float)$r['costo_unit'],4,'.',''),
      number_format((float)$r['total_costo'],2,'.',''),
      number_format((float)$r['saldo_valor'],2,'.','')
    ]);
  }
  exit;
}

// ---------- Export: PDF (Dompdf opcional) ----------
if ($export === 'pdf' && $prod) {
  // Requiere Dompdf:  composer require dompdf/dompdf
  require_once __DIR__.'/vendor/autoload.php';
  $html = '<h3>Kárdex – '.h($prod['codigo']).' '.h($prod['nombre']).'</h3>';
  $html.= '<table border="1" cellspacing="0" cellpadding="4" width="100%">
  <thead><tr>
    <th>Fecha</th><th>Tipo</th><th>Doc</th><th>Número</th>
    <th>Entrada</th><th>Salida</th><th>Saldo</th>
    <th>Costo Unit</th><th>Total Costo</th><th>Saldo Valor</th>
  </tr></thead><tbody>';
  foreach ($rows as $r) {
    $entrada = $r['tipo']==='INGRESO' ? (int)$r['cantidad'] : 0;
    $salida  = $r['tipo']==='EGRESO'  ? (int)$r['cantidad'] : 0;
    $html.= '<tr>
      <td>'.h($r['creado_en']).'</td>
      <td>'.h($r['tipo']).'</td>
      <td>'.h($r['factura_tipo']).'</td>
      <td>'.h($r['factura_numero']).'</td>
      <td style="text-align:right">'.($entrada?:'').'</td>
      <td style="text-align:right">'.($salida?:'').'</td>
      <td style="text-align:right">'.h($r['saldo_cant']).'</td>
      <td style="text-align:right">'.number_format((float)$r['costo_unit'],4).'</td>
      <td style="text-align:right">'.number_format((float)$r['total_costo'],2).'</td>
      <td style="text-align:right">'.number_format((float)$r['saldo_valor'],2).'</td>
    </tr>';
  }
  $html.= '</tbody></table>';

  $dompdf = new Dompdf\Dompdf();
  $dompdf->loadHtml($html);
  $dompdf->setPaper('A4', 'landscape');
  $dompdf->render();
  $dompdf->stream('kardex_'.$prod['codigo'].'.pdf');
  exit;
}

// ---------- Vista normal / Imprimir ----------
ob_start(); require __DIR__.'/layout.php';
?>
<h1 class="mb-3">Kárdex (Promedio Ponderado)</h1>

<form class="row g-3 mb-3" method="get">
  <div class="col-md-6">
    <label class="form-label">Producto</label>
    <select name="producto_id" class="form-select" required>
      <option value="">Seleccione…</option>
      <?php foreach($productos as $p): ?>
        <option value="<?= $p['id'] ?>" <?= $producto_id===$p['id']?'selected':'' ?>>
          <?= h($p['nombre']) ?> (<?= h($p['codigo']) ?>)
        </option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="col-md-6 d-flex align-items-end gap-2">
    <button class="btn btn-primary">Ver</button>
    <?php if($prod): ?>
      <a class="btn btn-outline-success" href="kardex.php?producto_id=<?= $producto_id ?>&export=csv">Exportar CSV</a>
      <a class="btn btn-outline-danger" href="kardex.php?producto_id=<?= $producto_id ?>&export=pdf">Exportar PDF</a>
      <a class="btn btn-outline-dark" href="kardex.php?producto_id=<?= $producto_id ?>&export=print" target="_blank">Imprimir</a>
    <?php endif; ?>
  </div>
</form>

<?php if($prod): ?>
  <div class="card mb-3">
    <div class="card-body">
      <strong>Producto:</strong> <?= h($prod['codigo'].' – '.$prod['nombre']) ?><br>
      <strong>Stock actual:</strong> <?= (int)$prod['stock'] ?> &nbsp; | &nbsp;
      <strong>Costo promedio:</strong> Q <?= number_format((float)$prod['costo_promedio'],4) ?> &nbsp; | &nbsp;
      <strong>Valor actual:</strong> Q <?= number_format((float)$prod['valor_actual'],2) ?>
    </div>
  </div>

  <div class="table-responsive">
    <table class="table table-sm table-striped align-middle">
      <thead class="table-light">
        <tr>
          <th>Fecha</th><th>Tipo</th><th>Doc</th><th>Número</th>
          <th class="text-end">Entrada</th><th class="text-end">Salida</th>
          <th class="text-end">Saldo</th><th class="text-end">Costo Unit</th>
          <th class="text-end">Total Costo</th><th class="text-end">Saldo Valor</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach($rows as $r): ?>
          <tr>
            <td><?= h($r['creado_en']) ?></td>
            <td><?= h($r['tipo']) ?></td>
            <td><?= h($r['factura_tipo']) ?></td>
            <td><?= h($r['factura_numero']) ?></td>
            <td class="text-end"><?= $r['tipo']==='INGRESO' ? (int)$r['cantidad'] : '' ?></td>
            <td class="text-end"><?= $r['tipo']==='EGRESO'  ? (int)$r['cantidad'] : '' ?></td>
            <td class="text-end"><?= (int)$r['saldo_cant'] ?></td>
            <td class="text-end"><?= number_format((float)$r['costo_unit'],4) ?></td>
            <td class="text-end"><?= number_format((float)$r['total_costo'],2) ?></td>
            <td class="text-end"><?= number_format((float)$r['saldo_valor'],2) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>

