@extends('layouts.app')

@section('content')
<style>
    @media print {
        .no-print, nav, .sidebar, form, .btn, footer, .navbar {
            display: none !important;
        }
        .no-print-chart {
            display: none !important;
        }
        body { background-color: #fff !important; font-size: 11pt; }
        .container-fluid { width: 100% !important; padding: 0 !important; margin: 0 !impor  tant; }
        .card { border: 1px solid #ddd !important; box-shadow: none !important; margin-bottom: 15px !important; page-break-inside: avoid; }
        .table-responsive { overflow: visible !important; }
        .print-header { display: block !important; margin-bottom: 15px; text-align: center; }
    }
    .print-header { display: none; }
</style>

<div class="container-fluid">
    
    <div class="print-header">
        <h2>Reporte Estratégico de Operaciones de Carga</h2>
        <p>Rango: {{ \Carbon\Carbon::parse($fechaInicio)->format('d/m/Y') }} al {{ \Carbon\Carbon::parse($fechaFin)->format('d/m/Y') }}</p>
        <hr>
    </div>

    <!-- Barra Superior -->
    <div class="d-flex justify-content-between align-items-center mb-4 no-print">
        <h2 class="h3 text-gray-800">Dashboard Estratégico de Operaciones</h2>
        <button onclick="window.print()" class="btn btn-primary shadow-sm">
            <i class="fas fa-print fa-sm text-white-50"></i> Imprimir / Exportar PDF
        </button>
    </div>

    <!-- Filtros Dinámicos -->
    <div class="card shadow mb-4 no-print">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary"><i class="fas fa-filter"></i> Filtros y Criterios</h6>
        </div>
        <div class="card-body">
            <form method="GET" action="{{ route('viajes.reporte_estrategico') }}" class="row g-3">
                <div class="col-md-2">
                    <label>Desde</label>
                    <input type="date" name="fecha_inicio" class="form-control" value="{{ $fechaInicio }}">
                </div>
                <div class="col-md-2">
                    <label>Hasta</label>
                    <input type="date" name="fecha_fin" class="form-control" value="{{ $fechaFin }}">
                </div>
                <div class="col-md-2">
                    <label>Tipo Operación</label>
                    <select name="tipo_operacion" class="form-control">
                        <option value="">Todas</option>
                        <option value="ventas" {{ $tipoOperacion == 'ventas' ? 'selected' : '' }}>Todas las Ventas (MGO e Ind.)</option>
                        <option value="1" {{ $tipoOperacion == '1' ? 'selected' : '' }}>Venta MGO</option>
                        <option value="2" {{ $tipoOperacion == '2' ? 'selected' : '' }}>Venta Industrial</option>
                        <option value="3" {{ $tipoOperacion == '3' ? 'selected' : '' }}>Fletes</option>
                        <option value="4" {{ $tipoOperacion == '4' ? 'selected' : '' }}>Compras</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label for="cliente_id">Clientes</label>
                    <select name="cliente_ids[]" id="cliente_id" class="form-control" multiple>
                        @foreach($clientes as $cli)
                            <option value="{{ $cli->id }}" {{ in_array($cli->id, $clienteIdsSeleccionados ?? []) ? 'selected' : '' }}>
                                @if($cli->parent == 0 || is_null($cli->parent))
                                    [Principal] {{ $cli->nombre }}
                                @else
                                    &#160;&#160;&#160;&#160;↳ {{ $cli->nombre }}
                                @endif
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label>Chofer</label>
                    <select name="chofer_id" class="form-control">
                        <option value="">Todos</option>
                        @foreach($choferes as $chofer)
                            <option value="{{ $chofer->id }}" {{ $choferId == $chofer->id ? 'selected' : '' }}>
                                {{ $chofer->persona->nombre }} {{ $chofer->persona->apellido }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label>Destino</label>
                    <select name="destino_ciudad" class="form-control">
                        <option value="">Todos</option>
                        @foreach($destinos as $dest)
                            <option value="{{ $dest }}" {{ $destino == $dest ? 'selected' : '' }}>{{ $dest }}</option>
                        @endforeach
                    </select>
                </div>

                <!-- Nuevos Campos: Tipo de Combustible y Agrupaciones extendidas -->
                <div class="col-md-2 mt-3">
                    <label>Tipo Combustible</label>
                    <select name="tipo_combustible_id" class="form-control border-info">
                        <option value="">Todos</option>
                        @foreach($tiposCombustible as $tc)
                            <option value="{{ $tc->id }}" {{ (isset($tipoCombustibleId) && $tipoCombustibleId == $tc->id) ? 'selected' : '' }}>
                                {{ $tc->nombre }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-3 mt-3">
                    <label>Agrupar Tabla</label>
                    <select name="agrupar_por" class="form-control border-primary fw-bold">
                        <option value="ninguno" {{ $agruparPor == 'ninguno' ? 'selected' : '' }}>Sin Agrupar (Detalle)</option>
                        <option value="tipo_operacion" {{ $agruparPor == 'tipo_operacion' ? 'selected' : '' }}>Por Tipo de Operación</option>
                        <option value="tipo_combustible" {{ $agruparPor == 'tipo_combustible' ? 'selected' : '' }}>Por Tipo de Combustible</option>
                        <option value="operacion_combustible" {{ $agruparPor == 'operacion_combustible' ? 'selected' : '' }}>Por Operación y Combustible</option>
                        <option value="cliente" {{ $agruparPor == 'cliente' ? 'selected' : '' }}>Por Cliente</option>
                        <option value="mes_anio" {{ $agruparPor == 'mes_anio' ? 'selected' : '' }}>Por Mes y Año</option>
                        <option value="chofer" {{ $agruparPor == 'chofer' ? 'selected' : '' }}>Por Chofer</option>
                        <option value="destino" {{ $agruparPor == 'destino' ? 'selected' : '' }}>Por Destino</option>
                    </select>
                </div>

                <div class="col-md-7 mt-3 d-flex justify-content-end align-items-end">
                    <button type="submit" class="btn btn-success px-4"><i class="fas fa-search"></i> Aplicar Filtros</button>
                </div>
            </form>
        </div>
    </div>

    <!-- TARJETA DE RESUMEN DE CLIENTE PRINCIPAL -->
   @if(isset($clientesSeleccionados) && $clientesSeleccionados->count() > 0)
        <div class="card border-left-info shadow mb-4">
            <div class="card-body">
                <div class="row align-items-center">
                    <div class="col mr-2">
                        <div class="text-xs font-weight-bold text-info text-uppercase mb-1">
                            Resumen de Despachos | {{ $clientesSeleccionados->count() > 1 ? 'Clientes Seleccionados' : ($esClientePrincipal ? 'Cliente Principal (Incluye Sucursales)' : 'Sucursal') }}
                        </div>
                        <div class="h5 mb-0 font-weight-bold text-gray-800">
                            {{ $clientesSeleccionados->pluck('nombre')->implode(', ') }}
                        </div>
                    </div>
                    <div class="col-auto text-center border-start px-4">
                        <div class="text-xs font-weight-bold text-uppercase text-muted">Total Despachos</div>
                        <div class="h4 mb-0 font-weight-bold text-primary">{{ number_format($totalDespachos) }}</div>
                    </div>
                    <div class="col-auto text-center border-start px-4">
                        <div class="text-xs font-weight-bold text-uppercase text-muted">Volumen Total Despachado</div>
                        <div class="h4 mb-0 font-weight-bold text-success">{{ number_format($totalLitros, 2) }} Lts</div>
                    </div>
                </div>
            </div>
        </div>
    @else
        <!-- KPIs GENERALES -->
        <div class="row mb-4">
            <div class="col-md-2 mb-2">
                <div class="card border-left-primary shadow h-100 py-2">
                    <div class="card-body">
                        <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">Total Viajes Procesados</div>
                        <div class="h4 mb-0 font-weight-bold text-gray-800">{{ number_format($totalViajes) }}</div>
                    </div>
                </div>
            </div>
            <div class="col-md-2 mb-2">
                <div class="card border-left-info shadow h-100 py-2">
                    <div class="card-body">
                        <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Total Despachos Realizados</div>
                        <div class="h4 mb-0 font-weight-bold text-gray-800">{{ number_format($totalDespachos) }}</div>
                    </div>
                </div>
            </div>
            <div class="col-md-3 mb-2">
                <div class="card border-left-success shadow h-100 py-2">
                    <div class="card-body">
                        <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Volumen Total Ventas</div>
                        <div class="h4 mb-0 font-weight-bold text-gray-800">{{ number_format($totalLitros, 2) }} Lts</div>
                    </div>
                </div>
            </div>
            <div class="col-md-2 mb-2">
                <div class="card border-left-info shadow h-100 py-2">
                    <div class="card-body">
                        <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Total Compras Realizadas</div>
                        <div class="h4 mb-0 font-weight-bold text-gray-800">{{ number_format($totalCompras) }}</div>
                    </div>
                </div>
            </div>
            <div class="col-md-3 mb-2">
                <div class="card border-left-success shadow h-100 py-2">
                    <div class="card-body">
                        <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Volumen Total Compras</div>
                        <div class="h4 mb-0 font-weight-bold text-gray-800">{{ number_format($totalLitrosCompras, 2) }} Lts</div>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <!-- GRILLA DE GRÁFICOS -->
    <div class="row">
        <div class="col-md-6 mb-4 chart-container" id="cardChartChoferes">
            <div class="card shadow">
                <div class="card-header py-3 d-flex justify-content-between align-items-center">
                    <h6 class="m-0 font-weight-bold text-primary">Viajes por Chofer</h6>
                    <div class="form-check form-switch no-print">
                        <input class="form-check-input print-toggle" type="checkbox" id="printChoferes" checked data-target="cardChartChoferes">
                        <label class="form-check-label small" for="printChoferes">Imprimir</label>
                    </div>
                </div>
                <div class="card-body"><div id="choferesChart" style="width:100%; min-height:280px;"></div></div>
            </div>
        </div>

        <div class="col-md-6 mb-4 chart-container" id="cardChartAyudantes">
            <div class="card shadow">
                <div class="card-header py-3 d-flex justify-content-between align-items-center">
                    <h6 class="m-0 font-weight-bold text-info">Viajes por Ayudante</h6>
                    <div class="form-check form-switch no-print">
                        <input class="form-check-input print-toggle" type="checkbox" id="printAyudantes" checked data-target="cardChartAyudantes">
                        <label class="form-check-label small" for="printAyudantes">Imprimir</label>
                    </div>
                </div>
                <div class="card-body"><div id="ayudantesChart" style="width:100%; min-height:280px;"></div></div>
            </div>
        </div>

        <div class="col-md-6 mb-4 chart-container" id="cardChartDestinos">
            <div class="card shadow">
                <div class="card-header py-3 d-flex justify-content-between align-items-center">
                    <h6 class="m-0 font-weight-bold text-success">Top Destinos</h6>
                    <div class="form-check form-switch no-print">
                        <input class="form-check-input print-toggle" type="checkbox" id="printDestinos" checked data-target="cardChartDestinos">
                        <label class="form-check-label small" for="printDestinos">Imprimir</label>
                    </div>
                </div>
                <div class="card-body"><div id="destinosChart" style="width:100%; min-height:280px;"></div></div>
            </div>
        </div>

        <div class="col-md-6 mb-4 chart-container" id="cardChartStatus">
            <div class="card shadow">
                <div class="card-header py-3 d-flex justify-content-between align-items-center">
                    <h6 class="m-0 font-weight-bold text-warning">Distribución por Estatus</h6>
                    <div class="form-check form-switch no-print">
                        <input class="form-check-input print-toggle" type="checkbox" id="printStatus" checked data-target="cardChartStatus">
                        <label class="form-check-label small" for="printStatus">Imprimir</label>
                    </div>
                </div>
                <div class="card-body"><div id="statusChart" style="width:100%; min-height:280px;"></div></div>
            </div>
        </div>
        @if($agruparPor === 'mes_anio')
            <div class="col-md-6 mb-4 chart-container" id="cardChartViajesMes">
                <div class="card shadow">
                    <div class="card-header py-3 d-flex justify-content-between align-items-center">
                        <h6 class="m-0 font-weight-bold text-primary">Viajes por Mes - Año</h6>
                        <div class="form-check form-switch no-print">
                            <input class="form-check-input print-toggle" type="checkbox" id="printViajesMes" checked data-target="cardChartViajesMes">
                            <label class="form-check-label small" for="printViajesMes">Imprimir</label>
                        </div>
                    </div>
                    <div class="card-body"><div id="viajesMesChart" style="width:100%; min-height:280px;"></div></div>
                </div>
            </div>

            <div class="col-md-6 mb-4 chart-container" id="cardChartVolumenMes">
                <div class="card shadow">
                    <div class="card-header py-3 d-flex justify-content-between align-items-center">
                        <h6 class="m-0 font-weight-bold text-success">Volumen por Mes - Año (Lts)</h6>
                        <div class="form-check form-switch no-print">
                            <input class="form-check-input print-toggle" type="checkbox" id="printVolMes" checked data-target="cardChartVolumenMes">
                            <label class="form-check-label small" for="printVolMes">Imprimir</label>
                        </div>
                    </div>
                    <div class="card-body"><div id="volumenMesChart" style="width:100%; min-height:280px;"></div></div>
                </div>
            </div>
        @endif
        @if(isset($clienteIdsSeleccionados) && count($clienteIdsSeleccionados) > 0)
            <div class="col-md-6 mb-4 chart-container" id="cardChartVolumenCliente">
                <div class="card shadow">
                    <div class="card-header py-3 d-flex justify-content-between align-items-center">
                        <h6 class="m-0 font-weight-bold text-success">Volumen Despachado por Cliente (Lts)</h6>
                        <div class="form-check form-switch no-print">
                            <input class="form-check-input print-toggle" type="checkbox" id="printVolCliente" checked data-target="cardChartVolumenCliente">
                            <label class="form-check-label small" for="printVolCliente">Imprimir</label>
                        </div>
                    </div>
                    <div class="card-body"><div id="volumenClienteChart" style="width:100%; min-height:280px;"></div></div>
                </div>
            </div>

            <div class="col-md-6 mb-4 chart-container" id="cardChartDespachosCliente">
                <div class="card shadow">
                    <div class="card-header py-3 d-flex justify-content-between align-items-center">
                        <h6 class="m-0 font-weight-bold text-primary">Cantidad de Despachos por Cliente</h6>
                        <div class="form-check form-switch no-print">
                            <input class="form-check-input print-toggle" type="checkbox" id="printDespCliente" checked data-target="cardChartDespachosCliente">
                            <label class="form-check-label small" for="printDespCliente">Imprimir</label>
                        </div>
                    </div>
                    <div class="card-body"><div id="despachosClienteChart" style="width:100%; min-height:280px;"></div></div>
                </div>
            </div>
        @endif
    </div>

    <!-- SECCIÓN DE TABLAS -->
    @if(isset($clienteIdsSeleccionados) && count($clienteIdsSeleccionados) > 0 && isset($tablaClientesFiltrados))
        <div class="card shadow mb-4">
            <div class="card-header py-3 bg-dark text-white">
                <h6 class="m-0 font-weight-bold"><i class="fas fa-user-tag"></i> Resumen de Clientes Seleccionados</h6>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-bordered table-striped" width="100%">
                        <thead class="table-dark">
                            <tr>
                                <th>#</th>
                                <th>Cliente Principal</th>
                                <th class="text-center">Total Viajes</th>
                                <th class="text-center">Total Despachos</th>
                                <th class="text-end">Volumen Total (Lts)</th>
                                <th class="text-center">% Part. Volumen</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($tablaClientesFiltrados as $item)
                                <tr>
                                    <td>{{ $loop->iteration }}</td>
                                    <td class="fw-bold">{{ $item['criterio'] }}</td>
                                    <td class="text-center">{{ $item['total_viajes'] }}</td>
                                    <td class="text-center">{{ $item['total_despachos'] }}</td>
                                    <td class="text-end text-success fw-bold">{{ number_format($item['total_litros'], 2) }}</td>
                                    <td class="text-center">
                                        {{ $totalLitros > 0 ? number_format(($item['total_litros'] / $totalLitros) * 100, 1) : 0 }}%
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-center">Sin información para los clientes seleccionados.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        

        @if($esClientePrincipal && isset($tablaAgrupadaSucursales) && $tablaAgrupadaSucursales->count() > 0)
            <div class="card shadow mb-4">
                <div class="card-header py-3 bg-secondary text-white">
                    <h6 class="m-0 font-weight-bold"><i class="fas fa-sitemap"></i> Desglose por Sucursales</h6>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-bordered table-striped" width="100%">
                            <thead class="table-secondary">
                                <tr>
                                    <th>#</th>
                                    <th>Sucursal / Razón Social</th>
                                    <th class="text-center">Total Viajes</th>
                                    <th class="text-center">Total Despachos</th>
                                    <th class="text-end">Volumen Total (Lts)</th>
                                    <th class="text-center">% Part. Volumen</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($tablaAgrupadaSucursales as $item)
                                    <tr>
                                        <td>{{ $loop->iteration }}</td>
                                        <td class="fw-bold">{{ $item['sucursal'] }}</td>
                                        <td class="text-center">{{ $item['total_viajes'] }}</td>
                                        <td class="text-center">{{ $item['total_despachos'] }}</td>
                                        <td class="text-end text-success fw-bold">{{ number_format($item['total_litros'], 2) }}</td>
                                        <td class="text-center">
                                            {{ $totalLitros > 0 ? number_format(($item['total_litros'] / $totalLitros) * 100, 1) : 0 }}%
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        @endif

        <div class="card shadow mb-4">
            <div class="card-header py-3 border-left-info">
                <h6 class="m-0 font-weight-bold text-info"><i class="fas fa-list"></i> Detalle de Despachos de Clientes Seleccionados</h6>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-bordered table-striped table-sm" width="100%">
                        <thead class="table-light">
                            <tr>
                                <th>ID Viaje</th>
                                <th>Fecha</th>
                                <th>Cliente Destinatario</th>
                                <th>Relación Jerárquica</th>
                                <th>Chofer</th>
                                <th>Destino</th>
                                <th>Combustible</th>
                                <th class="text-end">Volumen (Lts)</th>
                                <th>Operación</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($despachosDetalle as $d)
                                <tr>
                                    <td><a href="{{ route('viajes.show', $d['viaje_id']) }}" target="_blank">#{{ $d['viaje_id'] }}</a></td>
                                    <td>{{ \Carbon\Carbon::parse($d['fecha'])->format('d/m/Y H:i') }}</td>
                                    <td class="fw-bold">{{ $d['cliente_nombre'] }}</td>
                                    <td>
                                        @if($d['es_sucursal'])
                                            <span class="badge bg-warning text-dark">Sucursal de: {{ $d['padre_nombre'] }}</span>
                                        @else
                                            <span class="badge bg-success">Cliente Principal</span>
                                        @endif
                                    </td>
                                    <td>{{ $d['chofer'] }}</td>
                                    <td>{{ $d['destino'] ?? 'N/A' }}</td>
                                    <td class="text-center"><span class="badge bg-secondary">{{ $d['tipo_combustible'] ?? 'N/A' }}</span></td>
                                    <td class="text-end font-weight-bold text-success">{{ number_format($d['litros'], 2) }}</td>
                                    <td><span class="badge bg-info text-dark">{{ $d['tipo_operacion'] }}</span></td>
                                </tr>
                            @empty
                                <tr><td colspan="9" class="text-center">No hay despachos para los clientes seleccionados.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif
    @if(in_array($agruparPor, ['tipo_operacion', 'tipo_combustible', 'operacion_combustible']))
        
        <!-- TABLA RESUMEN AGRUPADO (Operaciones / Combustibles) -->
        <div class="card shadow mb-4">
            <div class="card-header py-3 bg-dark text-white">
                <h6 class="m-0 font-weight-bold">
                    <i class="fas fa-list-alt"></i> Resumen General: {{ ucwords(str_replace('_', ' ', $agruparPor)) }}
                </h6>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-bordered table-striped" width="100%">
                        <thead class="table-dark">
                            <tr>
                                <th>#</th>
                                <th>Clasificación</th>
                                <th class="text-center">Total Viajes</th>
                                <th class="text-end">Volumen Total (Lts)</th>
                                <th class="text-center">% Part. Viajes</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($tablaAgrupada as $item)
                                <tr>
                                    <td>{{ $loop->iteration }}</td>
                                    <td class="fw-bold">{{ $item['criterio'] }}</td>
                                    <td class="text-center">{{ $item['total_viajes'] }}</td>
                                    <td class="text-end text-success fw-bold">{{ number_format($item['total_litros'], 2) }}</td>
                                    <td class="text-center">
                                        {{ $totalViajes > 0 ? number_format(($item['total_viajes'] / $totalViajes) * 100, 1) : 0 }}%
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-center">Sin datos registrados para los filtros.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        @if($tablasPorTipo)
            @foreach($tablasPorTipo as $nombreTipo => $viajesTipo)
                <div class="card shadow mb-4">
                    <div class="card-header py-3 bg-light border-left-primary">
                        <h6 class="m-0 font-weight-bold text-primary">
                            <i class="fas fa-truck-loading"></i> Detalle: {{ $nombreTipo }}
                            <span class="badge bg-primary ms-2">{{ $viajesTipo->count() }} Viajes</span>
                        </h6>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-bordered table-striped table-sm" width="100%">
                                <thead class="table-secondary">
                                    <tr>
                                        <th>ID Viaje</th>
                                        <th>Fecha</th>
                                        @if($tipoOperacion == '4' || \Illuminate\Support\Str::contains(strtolower($nombreTipo), 'compra'))
                                            <th>N° Factura</th>
                                        @endif
                                        <th>Combustible</th>
                                        <th>Destino</th>
                                        <th>Chofer</th>
                                        <th>Ayudante</th>
                                        <th class="text-end">Volumen (Lts)</th>
                                        <th>Cliente(s) Despachado(s)</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($viajesTipo as $viaje)
                                        <tr>
                                            <td><a href="{{ route('viajes.show', $viaje->id) }}" target="_blank">#{{ $viaje->id }}</a></td>
                                            <td>{{ \Carbon\Carbon::parse($viaje->fecha_salida)->format('d/m/Y H:i') }}</td>
                                            @if($tipoOperacion == '4' || \Illuminate\Support\Str::contains(strtolower($nombreTipo), 'compra'))
                                                <td class="text-center fw-bold">
                                                    <span class="badge bg-secondary">{{ $viaje->numero_factura }}</span>
                                                </td>
                                            @endif
                                            <td class="text-center">
                                                <span class="badge bg-info text-dark">{{ $viaje->nombre_combustible }}</span>
                                            </td>
                                            <td>{{ $viaje->destino_ciudad ?? 'N/A' }}</td>
                                            <td>{{ $viaje->chofer->persona->nombre ?? 'N/A' }} {{ $viaje->chofer->persona->apellido ?? '' }}</td>
                                            <td>{{ $viaje->ayudante_chofer->persona->nombre ?? 'N/A' }} {{ $viaje->ayudante_chofer->persona->apellido ?? '' }}</td>
                                            <td class="text-end fw-bold">{{ number_format($viaje->litros_filtrados, 2) }}</td>
                                            <td><small>{{ $viaje->clientes_despachados }}</small></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            @endforeach
        @endif

    @elseif($agruparPor === 'cliente')
        <!-- TABLA RESUMEN POR CLIENTE PRINCIPAL -->
        <div class="card shadow mb-4">
            <div class="card-header py-3 bg-dark text-white">
                <h6 class="m-0 font-weight-bold"><i class="fas fa-user-tag"></i> Resumen Agrupado por Cliente Principal</h6>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-bordered table-striped" width="100%">
                        <thead class="table-dark">
                            <tr>
                                <th>#</th>
                                <th>Cliente Principal</th>
                                <th class="text-center">Total Viajes</th>
                                <th class="text-center">Total Despachos</th>
                                <th class="text-end">Volumen Total (Lts)</th>
                                <th class="text-center">% Part. Volumen</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($tablaAgrupada as $item)
                                <tr>
                                    <td>{{ $loop->iteration }}</td>
                                    <td class="fw-bold">{{ $item['criterio'] }}</td>
                                    <td class="text-center">{{ $item['total_viajes'] }}</td>
                                    <td class="text-center">{{ $item['total_despachos'] }}</td>
                                    <td class="text-end">{{ number_format($item['total_litros'], 2) }}</td>
                                    <td class="text-center">
                                        {{ $totalLitros > 0 ? number_format(($item['total_litros'] / $totalLitros) * 100, 1) : 0 }}%
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-center">Sin información de clientes.</td></tr>
                            @endforelse
                          </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- NUEVA TABLA: DESGLOSE POR SUCURSALES (Solo visible si es Cliente Principal) -->
        @if($esClientePrincipal && isset($tablaAgrupadaSucursales) && $tablaAgrupadaSucursales->count() > 0)
            <div class="card shadow mb-4">
                <div class="card-header py-3 bg-secondary text-white">
                    <h6 class="m-0 font-weight-bold">
                        <i class="fas fa-sitemap"></i> Desglose por Sucursales: {{ $clienteSeleccionado->nombre }}
                    </h6>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-bordered table-striped" width="100%">
                            <thead class="table-secondary">
                                <tr>
                                    <th>#</th>
                                    <th>Sucursal / Razón Social</th>
                                    <th class="text-center">Total Viajes</th>
                                    <th class="text-center">Total Despachos</th>
                                    <th class="text-end">Volumen Total (Lts)</th>
                                    <th class="text-center">% Part. Volumen</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($tablaAgrupadaSucursales as $item)
                                    <tr>
                                        <td>{{ $loop->iteration }}</td>
                                        <td class="fw-bold">{{ $item['sucursal'] }}</td>
                                        <td class="text-center">{{ $item['total_viajes'] }}</td>
                                        <td class="text-center">{{ $item['total_despachos'] }}</td>
                                        <td class="text-end text-success fw-bold">{{ number_format($item['total_litros'], 2) }}</td>
                                        <td class="text-center">
                                            {{ $totalLitros > 0 ? number_format(($item['total_litros'] / $totalLitros) * 100, 1) : 0 }}%
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        @endif

        <!-- TABLA CON EL DETALLE DE TODOS LOS DESPACHOS A PRINCIPALES Y SUCURSALES -->
        <div class="card shadow mb-4">
            <div class="card-header py-3 border-left-info">
                <h6 class="m-0 font-weight-bold text-info"><i class="fas fa-list"></i> Detalle General de Despachos a Clientes y Sucursales</h6>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-bordered table-striped table-sm" width="100%">
                        <thead class="table-light">
                            <tr>
                                <th>ID Viaje</th>
                                <th>Fecha</th>
                                <th>Cliente Destinatario</th>
                                <th>Relación Jerárquica</th>
                                <th>Chofer</th>
                                <th>Destino</th>
                                <th>Combustible</th>
                                <th class="text-end">Volumen (Lts)</th>
                                <th>Operación</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($despachosDetalle as $d)
                                <tr>
                                    <td><a href="{{ route('viajes.show', $d['viaje_id']) }}" target="_blank">#{{ $d['viaje_id'] }}</a></td>
                                    <td>{{ \Carbon\Carbon::parse($d['fecha'])->format('d/m/Y H:i') }}</td>
                                    <td class="fw-bold">{{ $d['cliente_nombre'] }}</td>
                                    <td>
                                        @if($d['es_sucursal'])
                                            <span class="badge bg-warning text-dark">Sucursal de: {{ $d['padre_nombre'] }}</span>
                                        @else
                                            <span class="badge bg-success">Cliente Principal</span>
                                        @endif
                                    </td>
                                    <td>{{ $d['chofer'] }}</td>
                                    <td>{{ $d['destino'] ?? 'N/A' }}</td>
                                    <td class="text-center">
                                        <span class="badge bg-secondary">{{ $d['tipo_combustible'] ?? 'N/A' }}</span>
                                    </td>
                                    <td class="text-end font-weight-bold text-success">{{ number_format($d['litros'], 2) }}</td>
                                    <td><span class="badge bg-info text-dark">{{ $d['tipo_operacion'] }}</span></td>
                                </tr>
                            @empty
                                <tr><td colspan="9" class="text-center">No hay despachos registrados.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    @elseif($agruparPor === 'chofer')
        <!-- TABLA CHOFERES -->
        <div class="card shadow mb-4">
            <div class="card-header py-3">
                <h6 class="m-0 font-weight-bold text-primary">Resumen Agrupado por Chofer</h6>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-bordered table-striped" width="100%">
                        <thead class="table-dark">
                            <tr>
                                <th>#</th>
                                <th>Chofer</th>
                                <th class="text-center">Total Viajes</th>
                                <th class="text-end">Volumen Total (Lts)</th>
                                <th class="text-center">% Part. Viajes</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($tablaAgrupada as $item)
                                <tr>
                                    <td>{{ $loop->iteration }}</td>
                                    <td class="fw-bold">{{ $item['criterio'] }}</td>
                                    <td class="text-center">{{ $item['total_viajes'] }}</td>
                                    <td class="text-end">{{ number_format($item['total_litros'], 2) }}</td>
                                    <td class="text-center">
                                        {{ $totalViajes > 0 ? number_format(($item['total_viajes'] / $totalViajes) * 100, 1) : 0 }}%
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-center">Sin información de choferes.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- TABLA AYUDANTES -->
        <div class="card shadow mb-4">
            <div class="card-header py-3">
                <h6 class="m-0 font-weight-bold text-info">Resumen Agrupado por Ayudante</h6>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-bordered table-striped" width="100%">
                        <thead class="table-info">
                            <tr>
                                <th>#</th>
                                <th>Ayudante</th>
                                <th class="text-center">Total Viajes</th>
                                <th class="text-end">Volumen Total (Lts)</th>
                                <th class="text-center">% Part. Viajes</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($tablaAgrupadaAyudantes as $item)
                                <tr>
                                    <td>{{ $loop->iteration }}</td>
                                    <td class="fw-bold">{{ $item['criterio'] }}</td>
                                    <td class="text-center">{{ $item['total_viajes'] }}</td>
                                    <td class="text-end">{{ number_format($item['total_litros'], 2) }}</td>
                                    <td class="text-center">
                                        {{ $totalViajes > 0 ? number_format(($item['total_viajes'] / $totalViajes) * 100, 1) : 0 }}%
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-center">Sin información de ayudantes.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    @elseif($agruparPor === 'destino')
        <!-- TABLA DESTINOS -->
        <div class="card shadow mb-4">
            <div class="card-header py-3">
                <h6 class="m-0 font-weight-bold text-primary">Resumen Agrupado por Destino</h6>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-bordered table-striped" width="100%">
                        <thead class="table-dark">
                            <tr>
                                <th>#</th>
                                <th>Destino</th>
                                <th class="text-center">Total Viajes</th>
                                <th class="text-end">Volumen Total (Lts)</th>
                                <th class="text-center">% Part. Viajes</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($tablaAgrupada as $item)
                                <tr>
                                    <td>{{ $loop->iteration }}</td>
                                    <td class="fw-bold">{{ $item['criterio'] }}</td>
                                    <td class="text-center">{{ $item['total_viajes'] }}</td>
                                    <td class="text-end">{{ number_format($item['total_litros'], 2) }}</td>
                                    <td class="text-center">
                                        {{ $totalViajes > 0 ? number_format(($item['total_viajes'] / $totalViajes) * 100, 1) : 0 }}%
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-center">Sin información de destinos.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @elseif($agruparPor === 'mes_anio')
        <div class="card shadow mb-4">
            <div class="card-header py-3 bg-dark text-white">
                <h6 class="m-0 font-weight-bold"><i class="fas fa-calendar-alt"></i> Resumen Mensual: Ventas vs. Compras</h6>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-bordered table-striped align-middle" width="100%">
                        <thead class="table-dark text-center">
                            <tr>
                                <th rowspan="2">#</th>
                                <th rowspan="2">Mes - Año</th>
                                <th colspan="3" class="bg-success text-white">Ventas</th>
                                <th colspan="2" class="bg-info text-dark">Compras</th>
                                <th class="bg-secondary text-white">Consolidado</th>
                            </tr>
                            <tr>
                                <th>Viajes</th>
                                <th>Despachos</th>
                                <th>Volumen (Lts)</th>
                                <th>Viajes</th>
                                <th>Volumen (Lts)</th>
                                <th>Dif. (C - V)</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($tablaAgrupada as $item)
                                @php $dif = $item['balance_litros'] ?? ($item['litros_ventas'] - $item['litros_compras']); @endphp
                                <tr>
                                    <td class="text-center">{{ $loop->iteration }}</td>
                                    <td class="fw-bold">{{ $item['criterio'] }}</td>
                                    <td class="text-center">{{ $item['viajes_ventas'] }}</td>
                                    <td class="text-center">{{ $item['despachos_ventas'] }}</td>
                                    <td class="text-end text-success fw-bold">{{ number_format($item['litros_ventas'], 2) }}</td>
                                    <td class="text-center">{{ $item['viajes_compras'] }}</td>
                                    <td class="text-end text-info fw-bold">{{ number_format($item['litros_compras'], 2) }}</td>
                                    <td class="text-end fw-bold {{ $dif >= 0 ? 'text-primary' : 'text-danger' }}">
                                        {{ number_format($dif, 2) }}
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="9" class="text-center">Sin datos registrados para el rango seleccionado.</td></tr>
                            @endforelse
                        </tbody>
                        @if($tablaAgrupada && $tablaAgrupada->count() > 0)
                            <tfoot class="table-light fw-bold">
                                <tr>
                                    <td colspan="2" class="text-end">TOTALES</td>
                                    <td class="text-center">{{ $tablaAgrupada->sum('viajes_ventas') }}</td>
                                    <td class="text-center">{{ $tablaAgrupada->sum('despachos_ventas') }}</td>
                                    <td class="text-end text-success">{{ number_format($tablaAgrupada->sum('litros_ventas'), 2) }}</td>
                                    <td class="text-center">{{ $tablaAgrupada->sum('viajes_compras') }}</td>
                                    <td class="text-end text-info">{{ number_format($tablaAgrupada->sum('litros_compras'), 2) }}</td>
                                    <td class="text-end">{{ number_format($tablaAgrupada->sum('litros_compras') - $tablaAgrupada->sum('litros_ventas'), 2) }}</td>
                                </tr>
                            </tfoot>
                        @endif
                    </table>
                </div>
            </div>
        </div>

        @if($tablasPorTipo)
            @foreach($tablasPorTipo as $nombreMes => $viajesMes)
                <div class="card shadow mb-4">
                    <div class="card-header py-3 bg-light border-left-primary">
                        <h6 class="m-0 font-weight-bold text-primary">
                            <i class="fas fa-calendar-day"></i> Detalle: {{ ucfirst($nombreMes) }}
                            <span class="badge bg-primary ms-2">{{ $viajesMes->count() }} Viajes</span>
                        </h6>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-bordered table-striped table-sm" width="100%">
                                <thead class="table-secondary">
                                    <tr>
                                        <th>ID Viaje</th>
                                        <th>Fecha</th>
                                        <th>Tipo Operación</th>
                                        <th>Combustible</th>
                                        <th>Destino</th>
                                        <th>Chofer</th>
                                        <th class="text-end">Volumen (Lts)</th>
                                        <th>Cliente(s) Despachado(s)</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($viajesMes as $viaje)
                                        <tr>
                                            <td><a href="{{ route('viajes.show', $viaje->id) }}" target="_blank">#{{ $viaje->id }}</a></td>
                                            <td>{{ \Carbon\Carbon::parse($viaje->fecha_salida)->format('d/m/Y H:i') }}</td>
                                            <td><span class="badge bg-light text-dark border">{{ $mapaTipos[$viaje->tipo_planificacion] ?? 'N/A' }}</span></td>
                                            <td class="text-center"><span class="badge bg-info text-dark">{{ $viaje->nombre_combustible }}</span></td>
                                            <td>{{ $viaje->destino_ciudad ?? 'N/A' }}</td>
                                            <td>{{ $viaje->chofer->persona->nombre ?? 'N/A' }} {{ $viaje->chofer->persona->apellido ?? '' }}</td>
                                            <td class="text-end fw-bold">{{ number_format($viaje->litros_filtrados, 2) }}</td>
                                            <td><small>{{ $viaje->clientes_despachados }}</small></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            @endforeach
        @endif

    @elseif(!isset($clienteIdsSeleccionados) || count($clienteIdsSeleccionados) === 0)
        <!-- TABLA DETALLADA GENERAL -->
        <div class="card shadow mb-4">
            <div class="card-header py-3">
                <h6 class="m-0 font-weight-bold text-primary">Detalle General de Viajes</h6>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-bordered table-striped table-hover" width="100%">
                        <thead class="table-dark">
                            <tr>
                                <th>ID Viaje</th>
                                <th>Fecha</th>
                                <th>Tipo Operación</th>
                                @if($tipoOperacion == '4')
                                    <th>N° Factura</th>
                                @endif
                                <th>Combustible</th>
                                <th>Destino</th>
                                <th>Chofer</th>
                                <th>Ayudante</th>
                                <th class="text-end">Volumen (Lts)</th>
                                <th>Cliente(s) Despachado(s)</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($viajes as $viaje)
                                <tr>
                                    <td><a href="{{ route('viajes.show', $viaje->id) }}" target="_blank">#{{ $viaje->id }}</a></td>
                                    <td>{{ \Carbon\Carbon::parse($viaje->fecha_salida)->format('d/m/Y H:i') }}</td>
                                    <td>
                                        <span class="badge bg-light text-dark border">
                                            {{ $mapaTipos[$viaje->tipo_planificacion] ?? 'N/A' }}
                                        </span>
                                    </td>
                                    @if($tipoOperacion == '4')
                                        <td class="text-center fw-bold">
                                            <span class="badge bg-secondary">{{ $viaje->numero_factura }}</span>
                                        </td>
                                    @endif
                                    <td class="text-center">
                                        <span class="badge bg-info text-dark">{{ $viaje->nombre_combustible }}</span>
                                    </td>
                                    <td>{{ $viaje->destino_ciudad }}</td>
                                    <td>{{ $viaje->chofer->persona->nombre ?? 'N/A' }}</td>
                                    <td>{{ $viaje->ayudante_chofer->persona->nombre ?? 'N/A' }}</td>
                                    <td class="text-end fw-bold">{{ number_format($viaje->litros_filtrados, 2) }}</td>
                                    <td><small>{{ $viaje->clientes_despachados }}</small></td>
                                </tr>
                            @empty
                                <tr><td colspan="{{ $tipoOperacion == '4' ? 10 : 9 }}" class="text-center">No se encontraron registros.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @elseif($agruparPor === 'mes_anio')
        <div class="card shadow mb-4">
            <div class="card-header py-3 bg-dark text-white">
                <h6 class="m-0 font-weight-bold"><i class="fas fa-calendar-alt"></i> Resumen Agrupado por Mes - Año</h6>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-bordered table-striped" width="100%">
                        <thead class="table-dark">
                            <tr>
                                <th>#</th>
                                <th>Mes - Año</th>
                                <th class="text-center">Total Viajes</th>
                                <th class="text-center">Total Despachos</th>
                                <th class="text-end">Volumen Total (Lts)</th>
                                <th class="text-center">% Part. Viajes</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($tablaAgrupada as $item)
                                <tr>
                                    <td>{{ $loop->iteration }}</td>
                                    <td class="fw-bold">{{ $item['criterio'] }}</td>
                                    <td class="text-center">{{ $item['total_viajes'] }}</td>
                                    <td class="text-center">{{ $item['total_despachos'] }}</td>
                                    <td class="text-end text-success fw-bold">{{ number_format($item['total_litros'], 2) }}</td>
                                    <td class="text-center">
                                        {{ $totalViajes > 0 ? number_format(($item['total_viajes'] / $totalViajes) * 100, 1) : 0 }}%
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-center">Sin datos registrados para el rango seleccionado.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        @if($tablasPorTipo)
            @foreach($tablasPorTipo as $nombreMes => $viajesMes)
                <div class="card shadow mb-4">
                    <div class="card-header py-3 bg-light border-left-primary">
                        <h6 class="m-0 font-weight-bold text-primary">
                            <i class="fas fa-calendar-day"></i> Detalle: {{ ucfirst($nombreMes) }}
                            <span class="badge bg-primary ms-2">{{ $viajesMes->count() }} Viajes</span>
                        </h6>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-bordered table-striped table-sm" width="100%">
                                <thead class="table-secondary">
                                    <tr>
                                        <th>ID Viaje</th>
                                        <th>Fecha</th>
                                        <th>Tipo Operación</th>
                                        <th>Combustible</th>
                                        <th>Destino</th>
                                        <th>Chofer</th>
                                        <th class="text-end">Volumen (Lts)</th>
                                        <th>Cliente(s) Despachado(s)</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($viajesMes as $viaje)
                                        <tr>
                                            <td><a href="{{ route('viajes.show', $viaje->id) }}" target="_blank">#{{ $viaje->id }}</a></td>
                                            <td>{{ \Carbon\Carbon::parse($viaje->fecha_salida)->format('d/m/Y H:i') }}</td>
                                            <td><span class="badge bg-light text-dark border">{{ $mapaTipos[$viaje->tipo_planificacion] ?? 'N/A' }}</span></td>
                                            <td class="text-center"><span class="badge bg-info text-dark">{{ $viaje->nombre_combustible }}</span></td>
                                            <td>{{ $viaje->destino_ciudad ?? 'N/A' }}</td>
                                            <td>{{ $viaje->chofer->persona->nombre ?? 'N/A' }} {{ $viaje->chofer->persona->apellido ?? '' }}</td>
                                            <td class="text-end fw-bold">{{ number_format($viaje->litros_filtrados, 2) }}</td>
                                            <td><small>{{ $viaje->clientes_despachados }}</small></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            @endforeach
        @endif
    @endif
</div>
@push('scripts')
<!-- HIGHCHARTS Y SCRIPT -->
<script src="https://code.highcharts.com/highcharts.js"></script>
<link href="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/css/tom-select.bootstrap5.min.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/js/tom-select.complete.min.js"></script>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        new TomSelect('#cliente_id', {
            plugins: ['remove_button'],
            create: false,
            maxItems: null,
            sortField: {
                field: "text",
                direction: "asc"
            },
            placeholder: "Seleccionar uno o más clientes..."
        });
    });
</script>

<script>
    (function() {
        document.addEventListener('change', function(e) {
            if (e.target && e.target.classList.contains('print-toggle')) {
                const targetId = e.target.getAttribute('data-target');
                const targetEl = document.getElementById(targetId);
                if (targetEl) {
                    if (e.target.checked) {
                        targetEl.classList.remove('no-print-chart');
                    } else {
                        targetEl.classList.add('no-print-chart');
                    }
                }
            }
        });

        function initDashboardCharts() {
            if (typeof Highcharts === 'undefined') return;

            const dataChoferes = @json($viajesPorChofer);
            const dataAyudantes = @json($viajesPorAyudante);
            const dataDestinos = @json($viajesPorDestino);
            const dataStatus = @json($viajesPorStatus);

            const formatPieData = (obj) => Object.keys(obj).map(key => ({ name: key, y: obj[key] }));

            const commonColumnOptions = {
                chart: { type: 'column' },
                title: { text: null },
                yAxis: { min: 0, title: { text: 'Cantidad' } },
                credits: { enabled: false }
            };

            const commonPieOptions = {
                chart: { type: 'pie' },
                title: { text: null },
                plotOptions: {
                    pie: {
                        allowPointSelect: true,
                        cursor: 'pointer',
                        dataLabels: { enabled: true, format: '<b>{point.name}</b>: {point.y}' }
                    }
                },
                credits: { enabled: false }
            };

            const dataVolumenCliente = @json($volumenPorCliente ?? []);
            const dataDespachosCliente = @json($despachosPorCliente ?? []);
            const dataViajesMes = @json($viajesPorMes ?? []);
            const dataVolumenMes = @json($volumenPorMes ?? []);

            if (document.getElementById('viajesMesChart')) {
                Highcharts.chart('viajesMesChart', Highcharts.merge(commonColumnOptions, {
                    xAxis: { categories: Object.keys(dataViajesMes) },
                    series: [{ name: 'Viajes', data: Object.values(dataViajesMes), color: '#4e73df' }]
                }));
            }

            if (document.getElementById('volumenMesChart')) {
                Highcharts.chart('volumenMesChart', Highcharts.merge(commonColumnOptions, {
                    xAxis: { categories: Object.keys(dataVolumenMes) },
                    yAxis: { min: 0, title: { text: 'Litros (Lts)' } },
                    series: [{ name: 'Volumen (Lts)', data: Object.values(dataVolumenMes), color: '#1cc88a' }]
                }));
            }

            if (document.getElementById('volumenClienteChart')) {
                Highcharts.chart('volumenClienteChart', Highcharts.merge(commonColumnOptions, {
                    xAxis: { categories: Object.keys(dataVolumenCliente) },
                    yAxis: { min: 0, title: { text: 'Litros (Lts)' } },
                    series: [{ name: 'Volumen (Lts)', data: Object.values(dataVolumenCliente), color: '#1cc88a' }]
                }));
            }

            if (document.getElementById('despachosClienteChart')) {
                Highcharts.chart('despachosClienteChart', Highcharts.merge(commonColumnOptions, {
                    xAxis: { categories: Object.keys(dataDespachosCliente) },
                    yAxis: { min: 0, title: { text: 'Despachos' } },
                    series: [{ name: 'Despachos', data: Object.values(dataDespachosCliente), color: '#4e73df' }]
                }));
            }

            if (document.getElementById('choferesChart')) {
                Highcharts.chart('choferesChart', Highcharts.merge(commonColumnOptions, {
                    xAxis: { categories: Object.keys(dataChoferes) },
                    series: [{ name: 'Viajes', data: Object.values(dataChoferes), color: '#4e73df' }]
                }));
            }

            if (document.getElementById('ayudantesChart')) {
                Highcharts.chart('ayudantesChart', Highcharts.merge(commonColumnOptions, {
                    xAxis: { categories: Object.keys(dataAyudantes) },
                    series: [{ name: 'Viajes', data: Object.values(dataAyudantes), color: '#36b9cc' }]
                }));
            }

            if (document.getElementById('destinosChart')) {
                Highcharts.chart('destinosChart', Highcharts.merge(commonPieOptions, {
                    plotOptions: { pie: { innerSize: '50%' } },
                    series: [{ name: 'Viajes', data: formatPieData(dataDestinos) }]
                }));
            }

            if (document.getElementById('statusChart')) {
                Highcharts.chart('statusChart', Highcharts.merge(commonPieOptions, {
                    series: [{ name: 'Viajes', data: formatPieData(dataStatus) }]
                }));
            }
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', initDashboardCharts);
        } else {
            initDashboardCharts();
        }
    })();
</script>
@endpush
@endsection