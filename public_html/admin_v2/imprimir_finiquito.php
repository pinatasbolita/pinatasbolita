<?php
require_once __DIR__ . '/includes/session_init.php';
if (!isset($_SESSION['admin_logueado']) || $_SESSION['admin_logueado'] !== true || ($_SESSION['admin_rol'] ?? '') !== 'superadmin') {
    http_response_code(403);
    exit('Acceso denegado');
}

$_GET['empleado_id'] = intval($_GET['empleado_id'] ?? 0);
ob_start();
include __DIR__ . '/calcular_salida.php';
$json = ob_get_clean();
$data = json_decode($json, true);

if (!$data || empty($data['ok'])) {
    exit('Error al calcular: ' . htmlspecialchars($data['error'] ?? 'desconocido'));
}

header('Content-Type: text/html; charset=UTF-8');
$es_liq = ($data['parametros']['tipo_salida'] === 'liquidacion');
$titulo = $es_liq ? 'RECIBO DE LIQUIDACIÓN' : 'RECIBO DE FINIQUITO';
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title><?= $titulo ?> — <?= htmlspecialchars($data['empleado']['nombre']) ?></title>
<style>
  body { font-family: Arial, sans-serif; color: #1e293b; max-width: 780px; margin: 24px auto; padding: 0 20px; font-size: 13px; }
  .header { display: flex; justify-content: space-between; align-items: center; border-bottom: 2px solid #6a0973; padding-bottom: 12px; margin-bottom: 18px; }
  .header img { height: 54px; }
  h1 { font-size: 18px; margin: 0; color: #6a0973; }
  .sub { font-size: 11px; color: #64748b; margin-top: 2px; }
  .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 8px 20px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 12px 14px; margin-bottom: 18px; }
  .grid div strong { color: #334155; }
  table { width: 100%; border-collapse: collapse; margin-bottom: 18px; }
  th, td { border-bottom: 1px solid #e2e8f0; padding: 8px 6px; text-align: left; }
  th { background: #f1f5f9; font-size: 11px; text-transform: uppercase; color: #475569; }
  td.num, th.num { text-align: right; }
  tr.total td { border-top: 2px solid #6a0973; border-bottom: none; font-size: 15px; font-weight: bold; color: #0f172a; padding-top: 12px; }
  .legal { font-size: 11px; color: #475569; line-height: 1.5; margin-bottom: 42px; text-align: justify; }
  .firmas { display: grid; grid-template-columns: 1fr 1fr; gap: 40px; margin-top: 30px; text-align: center; }
  .linea { border-top: 1px solid #334155; padding-top: 6px; font-weight: bold; font-size: 12px; }
  .no-print { margin-bottom: 14px; text-align: right; }
  .btn { background: #6a0973; color: #fff; border: none; padding: 8px 14px; border-radius: 6px; cursor: pointer; font-weight: bold; }
  @media print { .no-print { display: none; } body { margin: 0; } }
</style>
</head>
<body>
  <div class="no-print" style="display:flex; justify-content:flex-end; gap:8px;">
    <button class="btn" onclick="window.print()">Imprimir / Guardar PDF</button>
    <button class="btn" style="background:#e2e8f0; color:#334155;" onclick="window.close(); if(!window.closed) history.back();">Cerrar</button>
  </div>

  <div class="header">
    <div>
      <h1><?= $titulo ?></h1>
      <div class="sub">Piñatas Bolita · Cálculo conforme a la Ley Federal del Trabajo (México)</div>
    </div>
    <img src="https://www.pinatasbolita.com/Logo%20Pi%C3%B1atas%20Bolita_A.png" alt="Piñatas Bolita">
  </div>

  <div class="grid">
    <div><strong>Empleado:</strong> <?= htmlspecialchars($data['empleado']['nombre']) ?></div>
    <div><strong>Puesto:</strong> <?= htmlspecialchars($data['empleado']['puesto'] ?: '—') ?></div>
    <div><strong>Fecha de ingreso:</strong> <?= htmlspecialchars($data['empleado']['fecha_ingreso']) ?></div>
    <div><strong>Fecha de salida:</strong> <?= htmlspecialchars($data['parametros']['fecha_salida']) ?></div>
    <div><strong>Antigüedad:</strong> <?= number_format($data['parametros']['anios_exactos'], 2) ?> años (<?= $data['parametros']['dias_totales'] ?> días)</div>
    <div><strong>Salario diario efectivo:</strong> $<?= number_format($data['parametros']['salario_diario'], 2) ?> <?= $data['empleado']['es_parcial'] ? '(Media jornada)' : '(Jornada completa)' ?></div>
  </div>

  <table>
    <thead>
      <tr>
        <th>Concepto</th>
        <th>Detalle / Base de cálculo</th>
        <th class="num">Importe (MXN)</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($data['conceptos'] as $c): if ($c['monto'] <= 0) continue; ?>
      <tr>
        <td><strong><?= htmlspecialchars($c['nombre']) ?></strong></td>
        <td><?= htmlspecialchars($c['detalle']) ?></td>
        <td class="num">$<?= number_format($c['monto'], 2) ?></td>
      </tr>
      <?php endforeach; ?>
      <tr class="total">
        <td colspan="2">TOTAL NETO A RECIBIR</td>
        <td class="num">$<?= number_format($data['total'], 2) ?> MXN</td>
      </tr>
    </tbody>
  </table>

  <div class="legal">
    Recibí de Piñatas Bolita la cantidad total señalada en el presente documento por concepto de
    <?= $es_liq ? 'liquidación e indemnización legal' : 'finiquito de prestaciones proporcionales' ?>
    derivada de la terminación de la relación laboral al día <?= htmlspecialchars($data['parametros']['fecha_salida']) ?>,
    manifestando que no se me adeuda cantidad alguna por concepto de salarios, aguinaldo, vacaciones, prima vacacional ni ninguna otra prestación derivada de la Ley Federal del Trabajo.
  </div>

  <div class="firmas">
    <div>
      <div class="linea"><?= htmlspecialchars($data['empleado']['nombre']) ?></div>
      <div class="sub">Firma del Trabajador</div>
    </div>
    <div>
      <div class="linea">Piñatas Bolita</div>
      <div class="sub">Firma del Patrón / Representante</div>
    </div>
  </div>
</body>
</html>
