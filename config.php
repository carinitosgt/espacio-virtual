<?php
const DB_HOST = '127.0.0.1';
const DB_NAME = 'tienda';
const DB_USER = 'root';
const DB_PASS = ''; // XAMPP por defecto vacío

function db(): PDO {
  static $pdo;
  if (!$pdo) {
    $pdo = new PDO(
      'mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4',
      DB_USER, DB_PASS,
      [ PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC ]
    );
  }
  return $pdo;
}
function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function save_upload(string $field): ?string {
  if (!isset($_FILES[$field]) || $_FILES[$field]['error']===UPLOAD_ERR_NO_FILE) return null;
  if ($_FILES[$field]['error']!==UPLOAD_ERR_OK) throw new RuntimeException('Error al subir imagen');
  $tmp = $_FILES[$field]['tmp_name'];
  $info = getimagesize($tmp);
  if ($info===false) throw new RuntimeException('El archivo no es una imagen');
  $ext = image_type_to_extension($info[2], false);
  $ext = in_array($ext,['jpg','jpeg','png','gif','webp']) ? $ext : 'jpg';
  $name = bin2hex(random_bytes(8)).'.'.$ext;
  @mkdir(__DIR__.'/uploads',0777,true);
  if(!move_uploaded_file($tmp, __DIR__."/uploads/$name")) throw new RuntimeException('No se pudo guardar la imagen');
  return $name;
}

/** Aplica un movimiento de stock con transacción y registra en movimientos */
function aplicarMovimiento(
  int $producto_id,
  string $tipo,                  // 'INGRESO' | 'EGRESO'
  int $cantidad,
  ?string $factura_tipo = null,
  ?string $factura_numero = null,
  ?string $factura_fecha = null,
  ?string $tercero = null,
  ?string $nota = null,
  ?float $costo_unit_ingreso = null,   // requerido para INGRESO (PPM)
  ?string $forma_pago = 'CONTADO',     // nuevo: CONTADO | CREDITO (solo EGRESO)
  ?int $cliente_id = null,             // nuevo: cliente (solo EGRESO)
  ?float $precio_unit_venta = null     // nuevo: precio de venta usado en EGRESO
){
  if ($cantidad <= 0) throw new RuntimeException('Cantidad inválida');

  db()->beginTransaction();
  try {
    // Leer producto y bloquear
    $st = db()->prepare("SELECT id, stock, costo_promedio, precio FROM productos WHERE id=? FOR UPDATE");
    $st->execute([$producto_id]);
    $p = $st->fetch();
    if (!$p) throw new RuntimeException('Producto no encontrado');

    $stock_actual  = (int)$p['stock'];
    $costo_prom    = (float)$p['costo_promedio'];
    $valor_actual  = $stock_actual * $costo_prom; // saldo valor antes

    if ($tipo === 'INGRESO') {
      if ($costo_unit_ingreso === null) {
        throw new RuntimeException('Debe indicar costo unitario para el ingreso');
      }
      $nuevo_stock = $stock_actual + $cantidad;
      $nuevo_valor = $valor_actual + ($cantidad * $costo_unit_ingreso);
      $nuevo_costo_prom = ($nuevo_stock > 0) ? ($nuevo_valor / $nuevo_stock) : 0.0;

      db()->prepare("UPDATE productos SET stock=?, costo_promedio=? WHERE id=?")
         ->execute([$nuevo_stock, $nuevo_costo_prom, $producto_id]);

      // Ingreso: no hay precio de venta ni saldos de crédito
      db()->prepare(
        "INSERT INTO movimientos
         (producto_id,tipo,cantidad,factura_tipo,factura_numero,factura_fecha,tercero,nota,
          costo_unit,total_costo,saldo_cant,saldo_valor,
          forma_pago,cliente_id,precio_unit_venta,total_venta,saldo_venta)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
      )->execute([
        $producto_id,'INGRESO',$cantidad,$factura_tipo,$factura_numero,$factura_fecha,$tercero,$nota,
        $costo_unit_ingreso, $cantidad * $costo_unit_ingreso, $nuevo_stock, $nuevo_valor,
        null, null, null, null, null
      ]);

    } else { // EGRESO
      if ($stock_actual < $cantidad) throw new RuntimeException('Stock insuficiente');

      $costo_unit_egreso = $costo_prom;     // egreso al costo promedio (PPM)
      $nuevo_stock       = $stock_actual - $cantidad;
      $nuevo_valor       = $valor_actual - ($cantidad * $costo_unit_egreso);
      if ($nuevo_valor < 0) $nuevo_valor = 0.0;
      $nuevo_costo_prom  = ($nuevo_stock > 0) ? $costo_prom : 0.0;

      // Precio de venta: si no se envió, usar el precio vigente del producto
      if ($precio_unit_venta === null) $precio_unit_venta = (float)$p['precio'];
      $total_venta = $precio_unit_venta * $cantidad;
      $saldo_venta = ($forma_pago === 'CREDITO') ? $total_venta : null;

      db()->prepare("UPDATE productos SET stock=?, costo_promedio=? WHERE id=?")
         ->execute([$nuevo_stock, $nuevo_costo_prom, $producto_id]);

      db()->prepare(
        "INSERT INTO movimientos
         (producto_id,tipo,cantidad,factura_tipo,factura_numero,factura_fecha,tercero,nota,
          costo_unit,total_costo,saldo_cant,saldo_valor,
          forma_pago,cliente_id,precio_unit_venta,total_venta,saldo_venta)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
      )->execute([
        $producto_id,'EGRESO',$cantidad,$factura_tipo,$factura_numero,$factura_fecha,$tercero,$nota,
        $costo_unit_egreso, $cantidad * $costo_unit_egreso, $nuevo_stock, $nuevo_valor,
        $forma_pago, $cliente_id, $precio_unit_venta, $total_venta, $saldo_venta
      ]);
    }

    db()->commit();
  } catch (Throwable $e) {
    if (db()->inTransaction()) db()->rollBack();
    throw $e;
  }
}

/** Registrar un abono (pago) a un movimiento a crédito */
function registrarAbono(int $movimiento_id, float $monto, ?string $nota = null, ?string $fecha = null){
  if ($monto <= 0) throw new RuntimeException('Monto inválido');
  $fecha = $fecha ?: date('Y-m-d');

  db()->beginTransaction();
  try{
    // Leer y bloquear el movimiento
    $st = db()->prepare("SELECT id, saldo_venta FROM movimientos WHERE id=? AND forma_pago='CREDITO' FOR UPDATE");
    $st->execute([$movimiento_id]);
    $m = $st->fetch();
    if (!$m) throw new RuntimeException('Movimiento a crédito no encontrado');

    $saldo = (float)$m['saldo_venta'];
    if ($saldo <= 0) throw new RuntimeException('El movimiento no tiene saldo pendiente');

    $nuevo = max(0, $saldo - $monto);

    // Insertar pago
    db()->prepare("INSERT INTO pagos_credito (movimiento_id, fecha, monto, nota) VALUES (?,?,?,?)")
       ->execute([$movimiento_id, $fecha, $monto, $nota]);

    // Actualizar saldo
    db()->prepare("UPDATE movimientos SET saldo_venta=? WHERE id=?")->execute([$nuevo, $movimiento_id]);

    db()->commit();
  }catch(Throwable $e){
    if (db()->inTransaction()) db()->rollBack();
    throw $e;
  }
}


