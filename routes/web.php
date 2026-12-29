<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Auth;

// IMPORTACIÓN DE CONTROLADORES
use App\Http\Controllers\Admin\ClienteController as AdminClienteController;
use App\Http\Controllers\Admin\PedidoAdminController;
use App\Http\Controllers\ClienteController as PortalClienteController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Notifications\OrdenTrabajoCreada;
use App\Models\User;
use App\Models\Orden;
use App\Http\Controllers\ReporteEficienciaController;
use App\Http\Controllers\RRHH\EvaluacionesController;
use App\Http\Controllers\ModuloController;

use App\Http\Controllers\{
    DashboardController, VehiculoController, MarcaController, ModeloController,
    OrdenController, TanqueController, MovimientoCombustibleController,
    InventarioController, ProveedorController, PerfilController, UserController,
    DepositoController, AlmacenController, ChoferController, RrhhController,
    AlertaController, AccesoController, InspeccionController, PedidoController,
    ReporteController, AforoController, SearchController, DataDeletionController,
    ViajesController, TelegramController, PlanificacionMantenimientoController,
    ReportController, ClienteActivosController, NotificationController, PlanMayorController, LogisticaController,
    AlmacenLayoutController, ConteoController, GerentialReportController, PagoController, GuardiaController,
    ChequeoDepositoController, CombustibleController, LlenadoCupoPrepagadoController, 
    TransaccionCombustibleController, ConsumoOperativoController, TrasegadoController, ReversoCombustibleController,
    MermasController, VehiculoPrecargadoController, AbastecimientoTanqueController, ParametroController,
    ParametroManagerController, SalaControlController, CotizacionBunkeringController,ProductoMatrizController,
    PrecioBunkerHistoricoController, IaAdminController,GoogleAuthController
};

/* --- Rutas Públicas y Monitores --- */
Route::get('/sala-control', [SalaControlController::class, 'index'])->middleware('tv.auth')->name('sala.control');
Route::get('/api/sala-control/stream', [SalaControlController::class, 'getDataStream'])->middleware('tv.auth')->name('api.sala.control.stream');

Auth::routes(['reset' => false]);

Route::get('/', function () { return redirect()->route('login'); });
Route::get('/viajes/reporte-interno', [ViajesController::class, 'reporteDiario'])->name('reporte.operaciones.interno');
Route::get('/viajes/{id}/imprimir', [ViajesController::class, 'imprimir'])->name('viajes.imprimir');
Route::get('/reporte/flota-interno', [VehiculoController::class, 'reporteDisponibilidad'])->name('reporte.flota.interno');
Route::get('/reporte/mantenimiento-interno', [OrdenController::class, 'reporteGerencial'])->name('reporte.mantenimiento.interno');
Route::get('/vehiculos/disponibilidad/refresh', [VehiculoController::class, 'refreshDisponibilidad'])->name('vehiculos.disponibilidad.refresh');
Route::get('/reporte-admon', [GerentialReportController::class, 'admon'])->name('reporte.admon');

Route::get('/test-push', function () {
    $user = User::find(1);
    $orden = Orden::with('vehiculoBelong')->latest()->first(); 
    if (!$orden) return "No hay órdenes en la base de datos para probar.";
    $user->notify(new OrdenTrabajoCreada($orden)); 
    return "Notificación de prueba enviada a " . $user->nombre . " con la Orden #" . $orden->id;
});

// Recuperación de Contraseña y Registro Público
Route::get('/password/reset', [ForgotPasswordController::class, 'showLinkRequestForm'])->name('password.request');
Route::post('/password/reset/validar', [ForgotPasswordController::class, 'checkEmail'])->name('password.email.check');
Route::get('/registro-cliente', [PortalClienteController::class, 'showRegistrationForm'])->name('cliente.register');
Route::post('/registro-cliente', [PortalClienteController::class, 'store'])->name('cliente.register.store');
Route::get('/obtener-ciudades/{estado_id}', [PortalClienteController::class, 'getCiudades'])->name('ciudades.get');


/* --- Rutas Protegidas --- */
Route::middleware(['auth'])->group(function () {

    Route::get('/auth/google/conectar', [GoogleAuthController::class, 'redirectToGoogle']);
    // La ruta a donde Google devuelve al Jefe
    Route::get('/auth/google/callback', [GoogleAuthController::class, 'handleGoogleCallback']);

    // Utilidades y Seguridad de Usuario
    Route::post('/notifications/subscribe', [NotificationController::class, 'subscribe']);
    Route::get('/notifications/subscribe/get', [NotificationController::class, 'subscribe']);
    Route::get('/password/change', [UserController::class, 'showChangePassword'])->name('password.change');
    Route::post('/password/update', [UserController::class, 'updatePassword'])->name('password.update');
    Route::put('/depositos', [DepositoController::class, 'index'])->name('depositos');
    Route::get('/clientes/{id}/vehiculos', function($id) {
        return App\Models\Vehiculo::where('id_cliente', $id)->select('id', 'placa', 'alias')->get();
    });

    // Rutas operativas generales protegidas con el Middleware Dinámico
    Route::middleware(['can.access'])->group(function () {

        Route::get('/marcas/get-modelos', [MarcaController::class, 'getModelos'])->name('marcas.getModelos');
        Route::get('/vehiculos/inspeccion/{vehiculo_id}/{tipo}', [InspeccionController::class, 'create'])->name('inspeccion.create');
        Route::put('vehiculos/updatev/{id}', [VehiculoController::class, 'updateV'])->name('vehiculos.updatev');
        Route::get('/inspecciones/{inspeccion_id}/pdf', [InspeccionController::class, 'exportPdf'])->name('inspecciones.pdf');
        Route::get('/inspecciones/reporte/{fecha_inicio?}/{fecha_fin?}', [InspeccionController::class, 'reporte'])->name('inspecciones.reporte');
        Route::get('/reporte/vehiculos-disponibilidad', [VehiculoController::class, 'reporteDisponibilidad'])->name('vehiculos.reporte.disponibilidad');
        Route::get('/vehiculos/disponibilidad/print', [VehiculoController::class, 'printDisponibilidad'])->name('vehiculos.disponibilidad.print');
        Route::get('/vehiculos/report/pdf', [VehiculoController::class, 'reportPdf'])->name('vehiculos.report.pdf');
        Route::get('/documentacion/vehiculos/', [VehiculoController::class, 'controlDocumentacion'])->name('vehiculos.documentacion');
        Route::post('/vehiculos/documentacion/update', [VehiculoController::class, 'updateDocumento'])->name('vehiculos.documentacion.update');
        Route::get('/vehiculos/documento-detalle/{vehiculo_id}/{tipo_id}', [VehiculoController::class, 'getDocumentoDetalle'])->name('vehiculos.documentacion.detalle');
        Route::post('vehiculos/acoplar', [VehiculoController::class, 'acoplar'])->name('vehiculos.acoplar');
        Route::get('/vehiculos/desacoplar/{id}', [VehiculoController::class, 'desacoplar'])->name('vehiculos.desacoplar');
        Route::get('/vehiculos/ubicacion', [VehiculoController::class, 'ubicacionGeneral'])->name('vehiculos.ubicacion');
        Route::get('/vehiculos/inoperativo/{id}', [VehiculoController::class, 'marcarInoperativo'])->name('vehiculos.inoperativo');
        Route::get('/vehiculos/historial/{id?}', [VehiculoController::class, 'vistaHistorial'])->name('vehiculos.historial');
        
        Route::get('search/global', [SearchController::class, 'globalSearch'])->name('search.global');

        // Reportes y OT
        Route::put('reportes/{reporte}/estatus', [ReporteController::class, 'updateStatus'])->name('reportes.update.estatus'); 
        Route::post('reportes/{reporte}/generarot', [ReporteController::class, 'generarOT'])->name('reportes.generarot');  
        
        Route::prefix('reportes/eficiencia')->group(function () {
            Route::get('/', [ReporteEficienciaController::class, 'index'])->name('reporte.eficiencia');
            Route::post('/cerrar', [ReporteEficienciaController::class, 'cerrarMes'])->name('reporte.eficiencia.cerrar');
        });
            
        // Depósitos y Aforo
        Route::get('/depositos/{deposito}/aforo', [AforoController::class, 'showAforoTable'])->name('depositos.aforo.show');
        Route::get('/depositos/{deposito}/aforo/exportar', [AforoController::class, 'exportAforoTable'])->name('depositos.aforo.export');
        Route::put('/depositos/ajustedinamic', [DepositoController::class, 'ajusteDinamic'])->name('deposito.ajusteD');
        Route::put('/depositos/ajusteresguardo', [DepositoController::class, 'ajusteResguardo'])->name('deposito.ajusteR');
        
        Route::get('/reportes/gerencial', [ReportController::class, 'reporteGerencial'])->name('reportes.gerencial');
        Route::post('/whatsapp/send', [GerentialReportController::class, 'sendWhatsapp'])->name('whatsapp.send');
        Route::post('/guardias/send', [GuardiaController::class, 'sendWhatsapp'])->name('guardia.send');
        
        // Inventario y Almacén
        Route::post('store/entry', [InventarioController::class, 'entry'])->name('store.entry');
        Route::get('inventario/entry/{id?}', [InventarioController::class, 'createEntry'])->name('inventario.entry');
        Route::get('inventario/adjustment', [InventarioController::class, 'adjustment'])->name('inventario.adjustment');
        Route::get('/inventario/solicitudes', [InventarioController::class, 'requests'])->name('inventario.requests');
        Route::post('/inventario/solicitudes/{id}/approve', [InventarioController::class, 'approve'])->name('inventario.requests.approve');
        Route::post('/inventario/solicitudes/{id}/reject', [InventarioController::class, 'reject'])->name('inventario.requests.reject');
        Route::post('/inventario/solicitudes/{id}/dispatch', [InventarioController::class, 'dispatch'])->name('inventario.requests.dispatch');
        Route::post('/inventario/import/excel', [InventarioController::class, 'import'])->name('inventario.import');
        Route::get('/inventario/export/excel', [InventarioController::class, 'export'])->name('inventario.export');
        Route::get('inventario/compras/crear', [InventarioController::class, 'create'])->name('compras.create');
        Route::post('inventario/compras/guardar', [InventarioController::class, 'store'])->name('compras.store');
        Route::get('/ventas/create', [InventarioController::class, 'ventaCreate'])->name('ventas.create');
        Route::post('/ventas/store', [InventarioController::class, 'ventaStore'])->name('ventas.store');
        Route::post('/clientes/store-ajax', [PortalClienteController::class, 'storeAjax'])->name('clientes.storeAjax');  
        Route::get('/ventas/list', [InventarioController::class, 'ventaList'])->name('ventas.list'); 
        Route::get('/ventas/show/{id}', [InventarioController::class, 'ventaShow'])->name('ventas.show'); 
        Route::get('inventario/conteo/', [ConteoController::class, 'create'])->name('inventario.conteo');
        Route::post('inventario/conteo/guardar', [ConteoController::class, 'store'])->name('inventario.conteo.store');
        Route::get('inventario/conteo/estadisticas', [ConteoController::class, 'estadisticas'])->name('conteo.estadisticas');
        
        // Importaciones y Gestión de Choferes
        Route::get('choferes/importar', [ChoferController::class, 'showImportForm'])->name('choferes.show-import-form');
        Route::get('choferes/documentacion', [ChoferController::class, 'controlDocumentacion'])->name('choferes.documentacion');
        Route::post('/choferes/documentacion/update', [ChoferController::class, 'updateDocumento'])->name('choferes.documentacion.update');
        Route::get('/choferes/documento-detalle/{chofer_id}/{tipo_id}', [ChoferController::class, 'getDocumentoDetalle'])->name('choferes.documentacion.detalle');
        Route::post('choferes/importar', [ChoferController::class, 'importar'])->name('choferes.importar');
        Route::post('choferes/upload/doc/{id}',[ChoferController::class, 'uploadDocumento'])->name('choferes.upload.doc');
        Route::post('/choferes/update-cargo/{id}', [ChoferController::class, 'updateCargo'])->name('choferes.update-cargo');

        Route::get('/vehiculos/{id}/alertas-documentos', [VehiculoController::class, 'checkAlertasDocumentos']);
        Route::get('/vehiculos/import', [VehiculoController::class, 'importForm'])->name('vehiculos.import');
        Route::post('/vehiculos/import', [VehiculoController::class, 'importSave'])->name('vehiculos.import.save');
       // Route::get('clientes/import', [PortalClienteController::class, 'import'])->name('clientes.import');
        Route::post('clientes/handle', [PortalClienteController::class, 'handleImport'])->name('clientes.handleImport');
        Route::get('/usuarios/importar', [UserController::class, 'import'])->name('usuarios.importar');
        Route::post('/usuarios/importarP', [UserController::class, 'handleImport'])->name('usuarios.importarprocess');
        Route::get('/usuarios-adm', [UserController::class, 'index_adm'])->name('usuarios.index-adm');
        Route::patch('/usuarios/{id}/toggle-estatus', [UserController::class, 'toggleEstatus'])->name('usuarios.toggle-estatus');

        // Órdenes de Trabajo (OT)
        Route::post('ordenes/supplies', [OrdenController::class, 'storeSupply'])->name('ordenes.supplies.store');
        Route::get('/ot/create/{vehiculo_id}', [OrdenController::class, 'create'])->name('ot.create');
        Route::put('ordenes/supplies/{id}', [OrdenController::class, 'updateSupply'])->name('ordenes.supplies.update');
        Route::delete('ordenes/supplies/{id}', [OrdenController::class, 'deleteSupply'])->name('ordenes.supplies.delete');
        Route::post('/ordenes/{orden}/cerrar', [OrdenController::class, 'cerrarOrden'])->name('ordenes.cerrar');
        Route::post('/ordenes/{orden}/anular', [OrdenController::class, 'anularOrden'])->name('ordenes.anular');
        Route::post('/ordenes/{orden}/reactivar', [OrdenController::class, 'reactivarOrden'])->name('ordenes.reactivar');
        Route::get('ordenes/search-supplies', [OrdenController::class, 'searchSupplies'])->name('ordenes.search-supplies');
        Route::post('/ordenes/{id}/trabajo-externo', [OrdenController::class, 'addTrabajoExterno'])->name('ordenes.addTrabajoExterno');
        Route::delete('/ordenes/trabajos-externos/{id}/delete', [OrdenController::class, 'deleteTrabajoExterno'])->name('ordenes.deleteTrabajoExterno');
        Route::post('/ordenes/supplies/receive/{supply}', [OrdenController::class, 'markAsReceived'])->name('ordenes.supplies.receive');
        Route::post('/ordenes/compras/receive/{supply}', [OrdenController::class, 'markRequestReceived'])->name('ordenes.compras.receive');
        Route::get('ordenes/compras/{id_order?}/{id?}', [OrdenController::class, 'purchaseOrder'])->name('ordenes.compra');
        Route::post('/compras/actualizar-precio', [OrdenController::class,'actualizarPrecio'])->name('compras.actualizar_precio');
        Route::post('/compras/cambiar-estatus', [OrdenController::class,'cambiarEstatus'])->name('compras.cambiar_estatus');
        Route::post('/get-tempario-servicios', [OrdenController::class, 'getTemparioServicios'])->name('get.tempario_servicios');
        Route::post('/ordenes/{id}/trabajos/add', [OrdenController::class, 'addTrabajo'])->name('ordenes.addTrabajo');
        Route::delete('/ordenes/trabajos/{id}/delete', [OrdenController::class, 'deleteTrabajo'])->name('ordenes.deleteTrabajo');
        Route::post('/ordenes/{id}/addTrabajosMasivo', [OrdenController::class, 'addTrabajosMasivo'])->name('ordenes.addTrabajosMasivo');
        Route::post('/ordenes/trabajo/{id}/finalizar', [OrdenController::class, 'finalizarTrabajo'])->name('ordenes.trabajo.finalizar');
        Route::post('/ordenes/{id}/insumos/add', [OrdenController::class, 'addInsumo'])->name('ordenes.addInsumo');
        Route::get('/ordenes/{id}/imprimir', [OrdenController::class, 'imprimir'])->name('ordenes.imprimir');
        Route::put('/ordenes/{id}/insumos/edit', [OrdenController::class, 'editInsumo'])->name('ordenes.editInsumo');
        Route::get('/vehiculos/{id}/orden-abierta', [OrdenController::class, 'verificarOrdenAbierta'])->name('vehiculos.checkOrden');
        Route::post('ordenes/{id}/add-manual-supply', [OrdenController::class, 'addManualSupply'])->name('ordenes.addManualSupply');
        Route::delete('/ordenes/purchase/{id}/delete', [OrdenController::class, 'deleteManualSupply'])->name('ordenes.deleteManualSupply');
        Route::post('/ordenes/{id}/habilitar-unidad', [OrdenController::class, 'habilitarUnidad'])->name('vehiculos.habilitarUnidad');
        Route::get('/planes-mantenimiento/api/{id}', [OrdenController::class, 'getPlanApi'])->name('planes.api');
        Route::get('/planes-mantenimiento/formato', [OrdenController::class, 'getPlanFormato'])->name('planes.formato');
        Route::get('/ordenes/reporte-gerencial', [OrdenController::class, 'reporteGerencial'])->name('ordenes.reporte_gerencial');
        Route::post('/ordenes/reporte-gerencial/whatsapp', [OrdenController::class, 'enviarReporteWhatsapp'])->name('ordenes.enviar_whatsapp');
        Route::post('/ordenes/{id}/fotos/add', [OrdenController::class, 'addFotos'])->name('ordenes.fotos.add');
        Route::delete('/ordenes/fotos/{id}/delete', [OrdenController::class, 'destroyFoto'])->name('ordenes.fotos.destroy');
        Route::get('/plan-mayor', [PlanMayorController::class, 'index'])->name('plan_mayor.index');
        Route::post('/plan-mayor/toggle', [PlanMayorController::class, 'toggleItem'])->name('plan_mayor.toggle');
        Route::post('/plan-mayor/baremo/store', [PlanMayorController::class, 'storeBaremo'])->name('plan_mayor.baremo.store');
        Route::post('/plan-mayor/baremo/update', [PlanMayorController::class, 'updateBaremo'])->name('plan_mayor.baremo.update');
        Route::delete('/plan-mayor/baremo/{id}', [PlanMayorController::class, 'destroyBaremo'])->name('plan_mayor.baremo.destroy');

        // Permisos y Perfiles Dinámicos
        Route::resource('modulos', ModuloController::class)->except(['create', 'edit', 'show']);
        Route::post('modulos/{id}/toggle-visible', [ModuloController::class, 'toggleVisible'])->name('modulos.toggle-visible');
        Route::post('modulos/{id}/toggle-url-directa', [ModuloController::class, 'toggleUrlDirecta'])->name('modulos.toggle-url-directa');
        Route::get('/permisos', [AccesoController::class, 'index'])->name('permisos.index');
        Route::get('usuarios/{usuario}/permissions', [UserController::class, 'editPermissions'])->name('usuarios.edit_permissions');
        Route::put('usuarios/{usuario}/permissions', [UserController::class, 'updatePermissions'])->name('usuarios.update_permissions');
        Route::post('usuarios/{id}/update-single-permission', [UserController::class, 'updateSinglePermission'])->name('usuarios.update_single_permission');
        Route::resource('perfiles', PerfilController::class)->except(['edit']);
        Route::get('perfiles/{perfil}/permissions', [PerfilController::class, 'editPermissions'])->name('perfiles.edit_permissions');
        Route::put('perfiles/{perfil}/permissions', [PerfilController::class, 'updatePermissions'])->name('perfiles.update_permissions');
        Route::get('/api/permisos/{user}/get', [AccesoController::class, 'getPermissionsForUser'])->name('permisos.get');
        Route::post('/api/permisos/{user}/update', [AccesoController::class, 'updatePermissions'])->name('permisos.update');
        Route::get('perfiles/{id}/permisos', [PerfilController::class, 'getPermissions'])->name('perfiles.permisos');
        Route::get('perfiles/list', [PerfilController::class, 'list'])->name('perfiles.list');
        Route::post('perfiles/{id}/permisos', [PerfilController::class, 'updatePermissions'])->name('perfiles.permisos.update');
        Route::post('perfiles/{id}/toggle-estatus', [PerfilController::class, 'toggleEstatus'])->name('perfiles.toggle-estatus');
       
        // RRHH
        Route::prefix('rrhh')->name('rrhh.')->group(function () {
            Route::get('/cargos', [RrhhController::class, 'cargos'])->name('cargos');
            Route::post('/cargos', [RrhhController::class, 'storeCargo'])->name('cargos.store');
            Route::put('/cargos/{id}', [RrhhController::class, 'updateCargo'])->name('cargos.update');
            Route::delete('/cargos/{id}', [RrhhController::class, 'destroyCargo'])->name('cargos.destroy');
            Route::get('/departamentos', [RrhhController::class, 'departamentos'])->name('departamentos');
            Route::post('/departamentos', [RrhhController::class, 'storeDepartamento'])->name('departamentos.store');
            Route::put('/departamentos/{id}', [RrhhController::class, 'updateDepartamento'])->name('departamentos.update');
            Route::delete('/departamentos/{id}', [RrhhController::class, 'destroyDepartamento'])->name('departamentos.destroy');
            Route::get('/empleados', [RrhhController::class, 'index'])->name('empleados.index');
            Route::get('/empleados/crear', [RrhhController::class, 'create'])->name('empleados.create');
            Route::post('/empleados', [RrhhController::class, 'store'])->name('empleados.store');
            Route::get('/empleados/{id}', [RrhhController::class, 'show'])->name('empleados.show');
            Route::get('/empleado/{id}/editar', [RrhhController::class, 'edit'])->name('empleados.edit');
            Route::put('/empleados/{id}', [RrhhController::class, 'update'])->name('empleados.update');
            Route::delete('/empleados/{id}', [RrhhController::class, 'destroy'])->name('empleados.destroy');
            Route::post('/empleados/{id}/documento', [RrhhController::class, 'uploadDoc'])->name('documentos.upload');
            Route::get('/permisos', [RrhhController::class, 'permisos'])->name('permisos');
            Route::post('/permisos', [RrhhController::class, 'storePermiso'])->name('permisos.store');
            Route::patch('/permisos/{id}/estatus', [RrhhController::class, 'updateEstatusPermiso'])->name('permisos.estatus');    
        });

        Route::get('/rrhh/evaluacion-form/{id}/edit', [EvaluacionesController::class, 'edit'])->name('evaluacion_form.edit');
        Route::put('/rrhh/evaluacion-form/{id}/update', [EvaluacionesController::class, 'update'])->name('evaluacion_form.update');
        Route::get('/rrhh/evaluacion-form/{id}', [EvaluacionesController::class, 'create'])->name('evaluacion_form.create');
        Route::post('/rrhh/evaluacion-form/{id}', [EvaluacionesController::class, 'store'])->name('evaluacion_form.store');
        Route::get('/rrhh/resultados-sheets', [EvaluacionesController::class, 'generarReporte'])->name('reportes.sheets');

        Route::get('/guardias', [GuardiaController::class, 'index'])->name('guardias.index');
        Route::post('/guardias/store-ajax', [GuardiaController::class, 'storeAjax'])->name('guardias.storeAjax');
        Route::delete('/guardias/delete-ajax/{id}', [GuardiaController::class, 'destroyAjax'])->name('guardias.destroyAjax');
        Route::get('/guardias/reporte', [GuardiaController::class, 'report'])->name('guardias.reporte');
    
        // Combustible
        Route::prefix('combustible')->name('combustible.')->group(function () {
            Route::get('/recarga', [MovimientoCombustibleController::class, 'createRecarga'])->name('recarga');
            Route::post('/recargaStore', [MovimientoCombustibleController::class, 'storeRecarga'])->name('storeRecarga');
            Route::get('/despacholist', [MovimientoCombustibleController::class, 'despachoList'])->name('despachos.list');
            Route::post('/despacho-industrial/store', [MovimientoCombustibleController::class, 'storeDespachoIndustrial'])->name('storeDespachoIndustrial');
            Route::get('/despacho-industrial/create', [MovimientoCombustibleController::class, 'createDespachoIndustrial'])->name('createDespachoIndustrial');
            Route::get('/despacho-industrial/resumen', [MovimientoCombustibleController::class, 'resumenDespachos'])->name('resumenDesp');
            Route::post('/storeTraspaso', [MovimientoCombustibleController::class, 'storeTraspaso'])->name('storeTraspaso');
            Route::post('/update-field', [MovimientoCombustibleController::class, 'updateMovimientoField'])->name('updateMovimientoField');
            Route::post('/update-ticket', [MovimientoCombustibleController::class, 'updateTicket'])->name('updateTicket');
            Route::get('/estadisticas', [MovimientoCombustibleController::class, 'dashboardEstadistico'])->name('estadisticas');
            Route::get('/despacho-industrial/historial', [MovimientoCombustibleController::class, 'historialDespachosIndustrial'])->name('historialIndustrial');
            Route::get('/pedidos', [MovimientoCombustibleController::class, 'pedidos'])->name('pedidos');
            Route::post('/pedidos/{id}/aprobar', [MovimientoCombustibleController::class, 'aprobar'])->name('aprobar');
            Route::post('/pedidos/{id}/rechazar', [MovimientoCombustibleController::class, 'rechazar'])->name('rechazar');
            Route::get('/compra/crear', [MovimientoCombustibleController::class, 'createCompra'])->name('createCompra');
            Route::post('/solicitud', [MovimientoCombustibleController::class, 'storeCompra'])->name('storeCompra');
            Route::get('/compras',[MovimientoCombustibleController::class, 'comprasList'])->name('compras');
            Route::get('/flete/crear', [MovimientoCombustibleController::class, 'createFlete'])->name('createFlete');
            Route::post('/store-flete', [MovimientoCombustibleController::class, 'storeFlete'])->name('storeFlete');
            Route::get('/fletes',[MovimientoCombustibleController::class, 'fleteList'])->name('fletes');
            Route::post('/pedido/{id}/aprobar', [PedidoController::class, 'aprobar'])->name('pedido.aprobar');
            Route::post('/resumen', [MovimientoCombustibleController::class, 'generateInventoryCaption'])->name('resumen');
            Route::post('/pedido/{id}/despachar', [PedidoController::class, 'despachar'])->name('pedido.despachar');
            Route::get('/aprobados', [MovimientoCombustibleController::class, 'despachos'])->name('aprobados');
            Route::post('/despachos/{id}/despachar', [MovimientoCombustibleController::class, 'despachar'])->name('despachar');
            Route::get('/despacho', [MovimientoCombustibleController::class, 'createDespacho'])->name('despacho');
            Route::post('/despacho', [MovimientoCombustibleController::class, 'storeDespacho'])->name('storeDespacho');
            Route::get('/precarga', [MovimientoCombustibleController::class, 'createPrecarga'])->name('precarga');
            Route::post('/precarga', [MovimientoCombustibleController::class, 'storePrecarga'])->name('storePrecarga');
            Route::post('/aprobado', [MovimientoCombustibleController::class, 'storeAprobado'])->name('storeAprobado');
            Route::get('/prepago', [MovimientoCombustibleController::class, 'createPrepago'])->name('createPrepago');
            Route::post('/prepago/store', [MovimientoCombustibleController::class, 'storePrepago'])->name('storePrepago');
        });

        Route::post('/pedidos', [PedidoController::class, 'crearPedido'])->name('pedidos.store');
    
        // Viajes y Calendario
        Route::get('/viajes/calendario', [ViajesController::class, 'calendar'])->name('viajes.calendario');
        Route::get('/viajes/mgo', [ViajesController::class, 'createMGO'])->name('viajes.mgo');
        Route::get('viajes/dashboard', [ViajesController::class, 'dashboard'])->name('viajes.dashboard');
        Route::get('/viajes/{id}/assign', [ViajesController::class, 'assign'])->name('viajes.assign');
        Route::put('/viajes/{id}/assign', [ViajesController::class, 'processAssignment'])->name('viajes.processAssignment');    
        Route::get('viajes/{viaje}/viaticos/edit', [ViajesController::class, 'editViaticos'])->name('viajes.viaticos.edit');
        Route::put('viajes/{viaje}/viaticos', [ViajesController::class, 'updateViaticos'])->name('viajes.viaticos.update');
        Route::delete('/viajes/{id}', [ViajesController::class, 'destroy'])->name('viaje.destroy');
        Route::get('/viajes/{id}/edit', [ViajesController::class, 'edit'])->name('viaje.edit');
        Route::post('/viajes/mgo-store', [ViajesController::class, 'storeMGO'])->name('mgo.store');
        Route::put('/viajes/{id}/update-field', [ViajesController::class, 'updateField'])->name('viaje.update.field');
        Route::put('/viajes/{viajeId}/despachos/{despachoId}', [ViajesController::class, 'updateDespacho'])->name('despacho.update.field');
        Route::put('/viajes/{id}', [ViajesController::class, 'update'])->name('viaje.update');
        Route::get('/viajes/resumen-programacion/{id?}', [ViajesController::class, 'resumenProgramacion'])->name('viajes.resumenProgramacion');
        Route::get('viajes/report/index', [ViajesController::class, 'reportsIndex'])->name('reportes.viajes');
        Route::put('viajes/report/generate', [ViajesController::class, 'generateReport'])->name('viajes.report.generate');
        Route::get('viaticos/tabulador', [ViajesController::class, 'tabuladorIndex'])->name('viaticos.tabulador');
        Route::put('viaticos/tabulador/update', [ViajesController::class, 'tabuladorUpdate'])->name('viaticos.tabulador.update');
        Route::put('viaticos/parametros/update', [ViajesController::class, 'parametrosUpdate'])->name('viaticos.parametros.update');
        Route::get('eventos', [ViajesController::class, 'getCombinedEventos'])->name('eventos');
        Route::post('/viajes/{id}/enviar-whatsapp', [ViajesController::class, 'enviarWhatsappAjax']);
        Route::get('/viajes/reporte/{fecha?}', [ViajesController::class, 'reporteDiario'])->name('viajes.reporteDiario');
        Route::get('/viajes/reporte/print/{fecha?}', [ViajesController::class, 'reporteDiarioPrint'])->name('viajes.reporteDiario.print');

        Route::get('/reporte-gerencial', [GerentialReportController::class, 'index'])->name('reporte.gerencial');
        Route::get('/despachos/guia-distribucion/{viajeId}', [ViajesController::class, 'printGuiaDistribucion'])->name('despachos.guia_distribucion');
        Route::get('/despachos/boleta/{viajeId}', [ViajesController::class, 'showBoleta'])->name('despachos.boleta');
        Route::get('/despachos/nominacion/{viajeId}', [ViajesController::class, 'showNominacion'])->name('despachos.nominacion');

        // Mantenimiento, Alertas y Reportes Globales
        Route::get('/mantenimiento/planificacion', [PlanificacionMantenimientoController::class, 'index'])->name('mantenimiento.planificacion.index');
        Route::get('/api/mantenimiento/eventos', [PlanificacionMantenimientoController::class, 'getEventos'])->name('mantenimiento.planificacion.eventos');
        Route::post('/api/mantenimiento/planificar', [PlanificacionMantenimientoController::class, 'store'])->name('mantenimiento.planificacion.store');

        Route::get('/alertas', [AlertaController::class, 'index'])->name('alertas.index');
        Route::get('/alertas/read/{id}', [AlertaController::class, 'markAsRead'])->name('alertas.read');

        Route::get('/reportes-sistema', [ReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/export-pdf', [ReportController::class, 'exportPdf'])->name('reports.export_pdf');
        Route::post('/api/reports/summary', [ReportController::class, 'getSummary'])->name('reports.summary');

        Route::post('/send-telegram-photo', [TelegramController::class, 'sendPhoto'])->name('telegram.send.photo');
        Route::post('/send-telegram-message', [TelegramController::class, 'sendMessage'])->name('telegram.send.message');

        Route::get('/admin/principal', [DashboardController::class, 'adminPrincipal'])->name('dashboard.admin');
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

        // Logística y Almacenes
        Route::get('/logistica/almacen/{id}/disenar', [AlmacenLayoutController::class, 'disenar'])->name('almacen.layout.disenar');
        Route::post('/logistica/almacen/layout/guardar', [AlmacenLayoutController::class, 'guardarEstructura'])->name('almacen.layout.guardar');
        Route::post('/logistica/almacen/layout/guardar-drag', [AlmacenLayoutController::class, 'guardarEstructuraDrag'])->name('almacen.layout.guardar_drag');
        Route::post('/logistica/almacen/layout/inspeccionar', [AlmacenLayoutController::class, 'inspeccionarEstante'])->name('almacen.layout.inspeccionar');
        Route::post('/logistica/almacen/layout/redimensionar', [AlmacenLayoutController::class, 'redimensionarGrid'])->name('almacen.layout.redimensionar');
        Route::get('/logistica/almacen/{id}/3d', [AlmacenLayoutController::class, 'vista3D'])->name('almacen.layout.3d');
        Route::post('/almacen/layout/buscar-items', [AlmacenLayoutController::class, 'buscarItemsAAsignar'])->name('almacen.layout.buscar_items');
        Route::post('/almacen/layout/asignar-item', [AlmacenLayoutController::class, 'asignarItemUbicacion'])->name('almacen.layout.asignar_item');
        Route::post('/almacen/layout/reubicar-item', [AlmacenLayoutController::class, 'reubicarItemUbicacion'])->name('almacen.layout.reubicar_item');
        Route::post('/almacen/layout/vaciar-slot', [AlmacenLayoutController::class, 'vaciarItemUbicacion'])->name('almacen.layout.vaciar_slot');
        Route::post('/almacen/layout/actualizar-posicion-3d', [AlmacenLayoutController::class, 'actualizarPosicion3D'])->name('almacen.layout.actualizar_posicion_3d');
        Route::post('/almacen/layout/subdividir-slot', [AlmacenLayoutController::class, 'subdividirSlot'])->name('almacen.layout.subdividir_slot');
        Route::post('/almacen/layout/combinar-slots', [AlmacenLayoutController::class, 'combinarSlots'])->name('almacen.layout.combinar_slots');
        Route::get('/viajes/reporte-estrategico', [ViajesController::class, 'reporteEstrategico'])->name('viajes.reporte_estrategico');

        // Resource Controllers Maestros (Se auto-resuelven mediante el Middleware por el prefijo de la ruta)
        $resourceControllers = [
            'vehiculos'                   => VehiculoController::class,
            'viajes'                      => ViajesController::class,
            'marcas'                      => MarcaController::class,
            'modelos'                     => ModeloController::class,
            'choferes'                    => ChoferController::class,
            'ordenes'                     => OrdenController::class,
            'tanques'                     => TanqueController::class,
            'depositos'                   => DepositoController::class,
            'almacenes'                   => AlmacenController::class,
            'inventario'                  => InventarioController::class,
            'proveedores'                 => ProveedorController::class,
            'usuarios'                    => UserController::class,
            'inspecciones'                => InspeccionController::class,
            'pedidos'                     => PedidoController::class,
            'reportes'                    => ReporteController::class,
            'combustible'                 => MovimientoCombustibleController::class,
            'pagos'                       => PagoController::class,
        ]; 

        foreach ($resourceControllers as $prefix => $controller) {
            $name = str_replace('-', '', $prefix);
            Route::get($prefix . "/list", [$controller, 'list'])->name($name.'.list');
            Route::resource($prefix, $controller)->names($name);
        }
        Route::post('cotizacionesbunkering/store', [CotizacionBunkeringController::class, 'store'])->name('cotizacionesBunkering.store');
        Route::get('cotizacionesbunkering/show/{id}', [CotizacionBunkeringController::class, 'show'])->name('cotizaciones-bunkering.show');
        Route::get('cotizacionesbunkering/index', [CotizacionBunkeringController::class, 'index'])->name('cotizaciones-bunkering.index');
        Route::get('cotizacionesbunkering/create', [CotizacionBunkeringController::class, 'create'])->name('cotizaciones-bunkering.create');
        Route::get('cotizacionesbunkering/edit/{id}', [CotizacionBunkeringController::class, 'edit'])->name('cotizaciones-bunkering.edit');
        Route::put('cotizacionesbunkering/update/{id}', [CotizacionBunkeringController::class, 'update'])->name('cotizaciones-bunkering.update');

        Route::get('/reportes', [ReporteController::class, 'index'])->name('reportes.index');
        Route::get('/aforos', [AforoController::class, 'index'])->name('aforos.index');
        Route::get('/search', [SearchController::class, 'query'])->name('search');

        Route::get('/productos/matriz', [ProductoMatrizController::class, 'index'])->name('productos.matriz');
        Route::post('/productos/matriz', [ProductoMatrizController::class, 'updateBulk'])->name('productos.matriz.update');

        // Módulo de Combustibles
        Route::prefix('combustibles')->name('combustibles.')->group(function () {
            Route::get('/dashboard', [CombustibleController::class, 'index'])->name('dashboard');

            Route::prefix('depositos')->name('depositos.')->group(function () {
                Route::get('/', [DepositoController::class, 'index'])->name('index');
                Route::get('/crear', [DepositoController::class, 'create'])->name('create');
                Route::post('/guardar', [DepositoController::class, 'store'])->name('store');
                Route::get('/{id}/editar', [DepositoController::class, 'edit'])->name('edit');
                Route::put('/{id}/actualizar', [DepositoController::class, 'update'])->name('update');
                Route::delete('/{id}/eliminar', [DepositoController::class, 'destroy'])->name('destroy');
                Route::post('update-layout', [DepositoController::class, 'updateLayout'])->name('update-layout');
                Route::get('/{id}/aforo', [AforoController::class, 'showAforoTable'])->name('aforo.show');
                Route::get('/{id}/aforo/exportar', [AforoController::class, 'exportAforoTable'])->name('aforo.export');
            });

            Route::prefix('chequeos_depositos')->name('chequeos_depositos.')->group(function () {
                Route::get('/', [ChequeoDepositoController::class, 'index'])->name('index');
                Route::get('/crear', [ChequeoDepositoController::class, 'create'])->name('create');
                Route::post('/guardar', [ChequeoDepositoController::class, 'store'])->name('store');
                Route::get('/{id}', [ChequeoDepositoController::class, 'show'])->name('show');
            });

            Route::prefix('llenados_prepagados')->name('llenados_prepagados.')->group(function () {
                Route::get('/', [LlenadoCupoPrepagadoController::class, 'index'])->name('index');
                Route::get('/crear', [LlenadoCupoPrepagadoController::class, 'create'])->name('create');
                Route::post('/guardar', [LlenadoCupoPrepagadoController::class, 'store'])->name('store');
            });

            Route::prefix('consumos_operativos')->name('consumos_operativos.')->group(function () {
                Route::get('/', [ConsumoOperativoController::class, 'index'])->name('index');
                Route::get('/crear', [ConsumoOperativoController::class, 'create'])->name('create');
                Route::post('/guardar', [ConsumoOperativoController::class, 'store'])->name('store');
            });

            Route::prefix('trasegados')->name('trasegados.')->group(function () {
                Route::get('/', [TrasegadoController::class, 'index'])->name('index');
                Route::get('/crear/interno', [TrasegadoController::class, 'createInterno'])->name('create_interno');
                Route::get('/crear/inter-sede', [TrasegadoController::class, 'createInterSede'])->name('create_inter_sedes');
                Route::get('/crear/externo', [TrasegadoController::class, 'createExterno'])->name('create_externo');
                Route::post('/guardar', [TrasegadoController::class, 'store'])->name('store');
            });

            Route::prefix('reversos_combustibles')->name('reversos_combustibles.')->group(function () {
                Route::get('/', [ReversoCombustibleController::class, 'index'])->name('index');
                Route::get('/crear', [ReversoCombustibleController::class, 'create'])->name('create');
                Route::post('/guardar', [ReversoCombustibleController::class, 'store'])->name('store');
                Route::get('/saldos-pendientes', [ReversoCombustibleController::class, 'show'])->name('show');
            });

            Route::prefix('mermas')->name('mermas.')->group(function () {
                Route::get('/', [MermasController::class, 'index'])->name('index');
            });

            Route::prefix('precargas_vehiculos')->name('precargas_vehiculos.')->group(function () {
                Route::get('/', [VehiculoPrecargadoController::class, 'index'])->name('index');
                Route::get('/crear', [VehiculoPrecargadoController::class, 'create'])->name('create');
                Route::post('/guardar', [VehiculoPrecargadoController::class, 'store'])->name('store');
                Route::get('/historico', [VehiculoPrecargadoController::class, 'historico'])->name('historico');
                Route::patch('/{id}/finalizar', [VehiculoPrecargadoController::class, 'finalizar'])->name('finalizar');
            });

            Route::prefix('abastecimientos_tanques')->name('abastecimientos_tanques.')->group(function () {
                Route::get('/', [AbastecimientoTanqueController::class, 'index'])->name('index');
                Route::get('/crear', [AbastecimientoTanqueController::class, 'create'])->name('create');
                Route::post('/guardar', [AbastecimientoTanqueController::class, 'store'])->name('store');
            });

            Route::prefix('transacciones')->name('transacciones.')->group(function () {
                Route::get('/', [TransaccionCombustibleController::class, 'index'])->name('index');
                Route::get('/{id}', [TransaccionCombustibleController::class, 'show'])->name('show');
            });
        });

        // --- MÓDULO DE LOGÍSTICA ---
        Route::prefix('logistica')->name('logistica.')->group(function () {
            
            Route::get('/dashboard', [LogisticaController::class, 'dashboardLogistica'])->name('dashboard');
            Route::get('/planificacion', [LogisticaController::class, 'index'])->name('index');
            Route::get('/sobreconsumo', [LogisticaController::class, 'sobreconsumo'])->name('sobreconsumo');
            Route::get('/crear/{tipo?}', [LogisticaController::class, 'create'])->name('create');
            Route::post('/guardar', [LogisticaController::class, 'store'])->name('store');
            Route::get('/despachos/{id}/nota-entrega', [LogisticaController::class, 'imprimirNotaEntrega'])->name('despachos.nota_entrega');

            // --- Apartado "Compras" en Logística ---
            Route::prefix('compras')->name('compras.')->group(function () {
                Route::get('/', [LogisticaController::class, 'comprasIndex'])->name('index');
                Route::post('/{id}/factura', [LogisticaController::class, 'guardarFacturaCompra'])->name('guardar_factura');
                Route::get('/{id}/historial', [LogisticaController::class, 'historialFacturaCompra'])->name('historial');
            });

            // Búsqueda AJAX de coincidencia de nombres y creación rápida desde Planificación
            Route::get('/buscar-similares', [LogisticaController::class, 'buscarClientesSimilares'])->name('clientes.similares');
            Route::post('/clientes/store-rapido', [LogisticaController::class, 'storeClienteRapido'])->name('clientes.store_rapido');

            // Rutas para Edición
            Route::get('/{id}', [LogisticaController::class, 'show'])->name('show');
            Route::get('/{id}/editar', [LogisticaController::class, 'edit'])->name('edit');
            Route::put('/{id}/actualizar', [LogisticaController::class, 'update'])->name('update');
            Route::post('/{id}/cancelar', [LogisticaController::class, 'cancelar'])->name('cancelar');
            Route::post('/pedidos/{id}/rechazar', [PedidoAdminController::class, 'rechazar'])->name('rechazar');
        });

        Route::prefix('admin/bunker-historico')->name('bunker_historico.')->group(function () {
            Route::get('/', [PrecioBunkerHistoricoController::class, 'index'])->name('index');
            Route::get('/datos', [PrecioBunkerHistoricoController::class, 'obtenerDatos'])->name('datos');
            Route::post('/ejecutar-scraper', [PrecioBunkerHistoricoController::class, 'ejecutarScraperManualmente'])->name('ejecutar_scraper');
            Route::post('/sincronizar', [PrecioBunkerHistoricoController::class, 'sincronizarProducto'])->name('sincronizar');
        });

        Route::prefix('admin/ia')->group(function () {
            Route::get('/configuracion', [IaAdminController::class, 'index'])->name('admin.ia.index');
            Route::post('/settings/update', [IaAdminController::class, 'updateSettings'])->name('admin.ia.settings.update');
            
            // Rutas para gestionar herramientas (CRUD básico)
            Route::post('/tools', [IaAdminController::class, 'storeTool'])->name('admin.ia.tools.store');
            Route::put('/tools/{id}', [IaAdminController::class, 'updateTool'])->name('admin.ia.tools.update');
            Route::patch('/tools/{id}/toggle', [IaAdminController::class, 'toggleTool'])->name('admin.ia.tools.toggle');
        });

       

        // Módulo Administración Clientes (Combustibles)
        Route::prefix('admin-clientes')->name('clientes.')->group(function () {
            Route::get('/', [AdminClienteController::class, 'index'])->name('index');
            Route::get('/importar', [AdminClienteController::class, 'import'])->name('import');
            Route::post('/importar', [AdminClienteController::class, 'storeImport'])->name('importStore');
            Route::get('/crear', [AdminClienteController::class, 'create'])->name('create');
            Route::post('/', [AdminClienteController::class, 'store'])->name('store');
            Route::get('/{id}/expediente', [AdminClienteController::class, 'show'])->name('show');
            Route::get('/{id}/editar', [AdminClienteController::class, 'edit'])->name('edit');
            Route::put('/{id}/update', [AdminClienteController::class, 'update'])->name('update');
            Route::post('/clientes/{id}/generar-token', [AdminClienteController::class, 'generarToken'])->name('generar-token');
            Route::post('/clientes/documentos/store', [AdminClienteController::class, 'storeDocumento'])->name('documentos.store');
            Route::delete('/clientes/documentos/{id}/destroy', [AdminClienteController::class, 'destroyDocumento'])->name('documentos.destroy');
            Route::get('/clientes/documentos/{id}/descargar', [AdminClienteController::class, 'downloadDocumento'])->name('documentos.download');
            Route::post('/clientes/{id}/qr', [AdminClienteController::class, 'uploadQr'])->name('qr.upload');
            Route::delete('/clientes/{id}/qr', [AdminClienteController::class, 'destroyQr'])->name('qr.destroy');
            Route::post('/{id}/avanzar-paso', [AdminClienteController::class, 'avanzarPaso'])->name('avanzarPaso');
            Route::post('/{id}/aprobar', [AdminClienteController::class, 'aprobar'])->name('aprobar');
            Route::post('/{id}/rechazar', [AdminClienteController::class, 'rechazar'])->name('rechazar');
            Route::post('/{id}/inactivar', [AdminClienteController::class, 'inactivar'])->name('inactivar');
            Route::post('/{id}/reactivar', [AdminClienteController::class, 'reactivar'])->name('reactivar');
            Route::post('/{id}/ajustar-cupo', [AdminClienteController::class, 'ajustarCupo'])->name('ajustarCupo');
            Route::post('/{id}/gasco-cupo', [AdminClienteController::class, 'asignarCupoGasco'])->name('gasco.asignar');
            Route::post('/{id}/placas', [AdminClienteController::class, 'registrarPlaca'])->name('placas.store');
            Route::post('/placas/{placaId}/inactivar', [AdminClienteController::class, 'inactivarPlaca'])->name('placas.inactivar');
            Route::post('/{id}/choferes', [AdminClienteController::class, 'registrarChofer'])->name('choferes.store');
            Route::post('/choferes/{choferId}/inactivar', [AdminClienteController::class, 'inactivarChofer'])->name('choferes.inactivar');
        });

        // Módulo Lubricantes
        Route::prefix('admin-clientes-lubricantes')->name('clientes.lubricantes.')->group(function () {
            Route::get('/', [AdminClienteController::class, 'indexLubricantes'])->name('index');
            Route::post('/', [AdminClienteController::class, 'storeLubricante'])->name('store');
            Route::delete('/{id}', [AdminClienteController::class, 'destroyLubricante'])->name('destroy');
        });

        // Módulo Parámetros del Sistema
        Route::prefix('admin/parametros')->name('parametros.')->group(function () {

            // Panel de Pestañas (Consumo y Edición del Usuario)
            Route::get('/', [ParametroManagerController::class, 'panelIndex'])->name('index');
            Route::put('/update', [ParametroManagerController::class, 'update'])->name('update');

            // Builder / Manager (Creación y Gestión de Esquemas)
            Route::prefix('manager')->name('manager.')->group(function () {
                Route::get('/', [ParametroManagerController::class, 'managerIndex'])->name('index');
                Route::get('/create', [ParametroManagerController::class, 'create'])->name('create');
                Route::post('/store', [ParametroManagerController::class, 'store'])->name('store');
                Route::delete('/{parametro}', [ParametroManagerController::class, 'destroy'])->name('destroy');
                Route::get('/columnas/{tabla}', [ParametroManagerController::class, 'obtenerColumnas'])->name('columnas');
            });
        });

    });

    // Zona Clientes (Exclusivo Perfil 3 / Portal Clientes)
    Route::middleware(['role:3'])->prefix('mi-cuenta')->name('portal.clientes.')->group(function () {
        Route::get('/resumen', [PortalClienteController::class, 'index'])->name('index');
        Route::get('/mi-perfil', [PortalClienteController::class, 'perfil'])->name('perfil');
        Route::get('/pedidos', [PedidoController::class, 'index'])->name('pedidos.index');
        Route::get('/pedidos/nuevo', [PedidoController::class, 'create'])->name('pedidos.create');
        Route::post('/pedidos/guardar', [PedidoController::class, 'store'])->name('pedidos.store');
        Route::put('/pedidos/{id}/cancelar', [PedidoController::class, 'cancelar'])->name('pedidos.cancelar');
        Route::post('/perfil/actualizar', [PortalClienteController::class, 'updatePerfil'])->name('perfil.update');
        Route::post('/placas/registrar', [PortalClienteController::class, 'registrarPlaca'])->name('placas.store');
        Route::delete('/placas/{id}/inactivar', [PortalClienteController::class, 'inactivarPlaca'])->name('placas.destroy');
        Route::post('/choferes/registrar', [PortalClienteController::class, 'registrarChofer'])->name('choferes.store');
        Route::delete('/choferes/{id}/inactivar', [PortalClienteController::class, 'inactivarChofer'])->name('choferes.destroy');
        Route::post('/documentos/cargar', [PortalClienteController::class, 'storeDocumento'])->name('documentos.store');
        Route::get('/documentos/{id}/descargar', [PortalClienteController::class, 'downloadDocumento'])->name('documentos.download');
        Route::get('/viajes/{id}/rastreo', [PortalClienteController::class, 'rastreoGps'])->name('viajes.rastreo');
    });

});