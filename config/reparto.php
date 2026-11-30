<?php

/**
 * Reparto de la facturación de un cliente entre quienes lo llevan (30-nov-2026, correo de Susana «Control facturación»).
 * Cada cliente tiene filas en `entidad_repartos` (persona + %). Lo que no está repartido (100 − suma) queda «sin asignar» (va con Alex):
 * RUR, Dolors y Milimétrica no llevan filas. `retencion` = % de IRPF que se descuenta de la base a esa persona al repartir.
 */
return [
    'personas' => [
        'marta'  => ['nombre' => 'Marta (RUR)', 'retencion' => 0],
        'susana' => ['nombre' => 'Susana',      'retencion' => 15],
        'julia'  => ['nombre' => 'Júlia',       'retencion' => 0],
    ],
];
