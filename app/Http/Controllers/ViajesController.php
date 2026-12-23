<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\Viaje;
use App\Models\TabuladorViatico;
use App\Services\FcmNotificationService;
use App\Models\ViaticoViaje;
use App\Models\User;
use App\Models\Vehiculo;
use App\Models\Parametro;
use App\Models\Chofer;
use App\Models\Cliente;
use App\Models\Persona;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\Log;
use App\Models\DespachoViaje;
use Illuminate\Support\Facades\DB;
use App\Models\Pedido;
use App\Models\MovimientoCombustible;
use App\Models\Producto;
use App\Models\Guia;
use App\Models\Buques;
use App\Models\Muelles;
use App\Models\CaptacionCliente;
use App\Models\Deposito;
use App\Models\CompraCombustible;
use App\Models\TipoCombustible;
use Illuminate\Support\Facades\Http;
use App\Traits\HasReportesHistoricos;
use App\Models\ReporteHistorico;

class ViajesController extends Controller
{
    use HasReportesHistoricos;

 public function index()
    {
        return view('viajes.index');
    }

    /**
     * Muestra el listado/historial de viajes.
     */
    public function list()
    {
        // Obtener el estado de filtro de la solicitud
        $status = request('status');

        $query = Viaje::with(['chofer','cliente']);

        // Aplicar filtro si existe
        if ($status) {
            $query->where('status', $status);
        }

        // Obtener viajes y paginarlos
        $viajes = $query->latest()->paginate(15);

        return view('viajes.list', compact('viajes'));
    }

    /**
     * Muestra el formulario para crear un nuevo viaje.
     */
    public function create()
    {
        // En un escenario real, aquí se cargan dinámicamente:
        $choferes = Chofer::with('persona')->get();
        $vehiculos = Vehiculo::where('es_flota',true)->get(['id', 'placa', 'flota']);
        $cisternas = Vehiculo::where('es_flota',true)->where('tipo',2)->get(['id', 'placa', 'flota']);
        $destino = TabuladorViatico::orderBy('destino', 'asc')->pluck('destino')->unique();
        $clientes = Cliente::where('status',2)->orderBy('nombre', 'asc')->get(['id','nombre','alias']);
        
        return view('viajes.create', compact('choferes', 'vehiculos', 'destino', 'clientes', 'cisternas'));
    }

     public function assign($id)
    {
        $viaje = Viaje::findOrFail($id);
        
        // Cargar los recursos necesarios para la asignación
        // Asumiendo que Chofer::with('persona') es la forma correcta de cargar los choferes disponibles
        $choferes = Chofer::with('persona')->get(); 
        $vehiculos = Vehiculo::where('es_flota',true)->where('estatus', 1)->get(['id', 'placa', 'flota']);
        $clientes = Cliente::where('status',1)->orderBy('nombre', 'asc')->get(['id','nombre']);

        //  if($viaje->chofer_id != null){
        //     return redirect()->route('viajes.list')->with('info', 'El viaje ya tiene chofer asignado.');
        //  }
        
        //  if($viaje->vehiculo_id != null){
        //     return redirect()->route('viajes.list')->with('info', 'El viaje ya tiene vehículo asignado.');
        //  }
        
        return view('viajes.assign', compact('viaje', 'choferes', 'vehiculos', 'clientes'));
    }

     public function processAssignment(Request $request, $id)
    {
        $viaje = Viaje::findOrFail($id);

        $validated = $request->validate([
            'chofer_id' => 'required|exists:choferes,id', // Asumo que el ID en Viaje apunta a choferes.id
            'vehiculo_id' => 'required|exists:vehiculos,id',
            'ayudante' => 'nullable|integer|min:0',
            'custodia_count' => 'nullable|integer|min:0',
        ]);
        
        // Actualizar el viaje con los recursos asignados
        $viaje->update([
            'chofer_id' => $validated['chofer_id'],
            'vehiculo_id' => $validated['vehiculo_id'],
            'ayudante' => $validated['ayudante'] ?? 0,
            'custodia_count' => $validated['custodia_count'] ?? 0,
            'status' => 'Programado', // Cambia el estado para el siguiente paso (Viáticos)
        ]);

        return redirect()->route('viajes.list')->with('success', 
            "Asignación de recursos completada para el viaje a {$viaje->destino_ciudad}. Estado: PENDIENTE DE VIÁTICOS.");
    }

    /**
     * Muestra los detalles de un viaje específico.
     * Carga todas las relaciones necesarias para la vista de detalle.
     */
    public function show(Viaje $viaje)
    {
         // Eager load todas las relaciones necesarias para la vista de detalle
        $viaje->load(['chofer.persona', 'ayudante_chofer.persona', 'vehiculo', 'despachos.cliente', 'viaticos.ajustadoPor']);   
        return view('viajes.show', compact('viaje'));
    }


    /**
     * Genera el cuadro de viáticos para un viaje recién creado.
     * @param Viaje $viaje
     * @param TabuladorViatico $tabulador
     */
    private function generarCuadroViaticos(Viaje $viaje, TabuladorViatico $tabulador,$cantidadDespachos): void
    {
        $fecha_salida = $viaje->fecha_salida;
        $viatico=false;
        $totalPersonas = 1  + $viaje->custodia_count;
        $parametros = Parametro::all()->keyBy('nombre')
            ->map(function($item) {
                return $item->valor;
            });
            //dd($parametros);
            // Lista de conceptos a generar (usando el Tabulador)
        $conceptos = [
            // Pagos Fijos
            ['concepto' => 'Pago Chofer', 'monto' => $tabulador->pago_chofer * $cantidadDespachos, 'cantidad' => $cantidadDespachos, 'editable' => false],
            ['concepto' => 'Pago Ayudantes', 'monto' => $tabulador->pago_ayudante * $cantidadDespachos, 'cantidad' => $cantidadDespachos, 'editable' => false],
        ];      
            // Viáticos de Comida (por persona, por día)
            if($tabulador->viatico_desayuno > 0 ){
                $viatico=true;
                $conceptos[] = ['concepto' => 'Viático Desayuno', 'monto' => $tabulador->viatico_desayuno , 'cantidad' => $totalPersonas, 'editable' => true];
            }
            if($tabulador->viatico_almuerzo > 0 ){
                $viatico=true;
                $conceptos[] = ['concepto' => 'Viático Almuerzo', 'monto' => $tabulador->viatico_almuerzo , 'cantidad' => $totalPersonas, 'editable' => true];
            }
            if($tabulador->viatico_cena > 0 ){
                $viatico=true;
                $conceptos[] = ['concepto' => 'Viático Cena', 'monto' => $tabulador->viatico_cena, 'cantidad' => $totalPersonas, 'editable' => true];
            }
            // Pernocta y Peajes
            if($tabulador->costo_pernocta > 0 ){
                $viatico=true;
                $conceptos[] =['concepto' => 'Costo Pernocta', 'monto' => $tabulador->costo_pernocta, 'cantidad' => $totalPersonas, 'editable' => true];
            }
            if($tabulador->peajes > 0 ) {
                $conceptos[] =['concepto' => 'Peajes (Ida y Vuelta)', 'monto' => $tabulador->peajes * $parametros['peaje'] , 'cantidad' => 1, 'editable' => true];
            }
            if($viatico==true){
                $viaje->has_viatico=true;
                $viaje->save();
            };
        // Guardar cada concepto en la tabla 'viaticos_viaje'
        foreach ($conceptos as $item) {
            if ($item['cantidad'] > 0) {
                ViaticoViaje::create([
                    'viaje_id' => $viaje->id,
                    'concepto' => $item['concepto'],
                    'monto_base' => $item['monto'],
                    'cantidad' => $item['cantidad'],
                    'es_editable' => $item['editable'],
                ]);
            }
        }
    }

    /**
     * Procesa la creación de un nuevo viaje.
     */
     public function store(Request $request)
    {
        // 1. Validación de la entrada
        $request->validate([
            'destino_ciudad' => 'required|string',
            'fecha_salida' => 'required|date',
            // El campo 'despachos' debe ser un array y tener al menos una entrada.
            'despachos' => 'required|array|min:1', 
            // Reglas para cada elemento dentro del array 'despachos'
            'despachos.*.litros' => 'required|numeric|min:0.01',
            // Cada despacho debe tener O cliente_id O otro_cliente.
            'despachos.*.cliente_id' => 'nullable|exists:clientes,id',
            'despachos.*.otro_cliente' => 'nullable|string|max:255',
        ], [
            'despachos.required' => 'Debe agregar al menos un despacho de cliente.',
            'despachos.*.litros.required' => 'La cantidad de litros es requerida para cada despacho.',
            'despachos.*.litros.min' => 'La cantidad de litros debe ser mayor a cero.',
        ]);

        // Validación de exclusividad: Asegurar que se haya llenado Cliente ID o Otro Cliente
        foreach ($request->despachos as $index => $despacho) {
            if (empty($despacho['cliente_id']) && empty($despacho['otro_cliente'])) {
                return back()->withInput()->withErrors([
                    "despachos.$index.cliente_id" => 'Debe seleccionar un cliente o especificar "Otro Cliente".',
                    "despachos.$index.otro_cliente" => 'Debe seleccionar un cliente o especificar "Otro Cliente".',
                ]);
            }
        }

        // 2. Buscar tarifa en el Tabulador para el destino principal
        $tabulador = TabuladorViatico::where('destino', $request->destino_ciudad)->first();

        if (!$tabulador) {
            return back()->withInput()->with('error', 'No se encontró una tarifa de viáticos para esa ciudad.');
        }

        try {
            DB::beginTransaction();
            $status = 'PENDIENTE_ASIGNACION';
            if($request->chofer_id != null && $request->vehiculo_id != null || $request->otro_chofer != null && $request->otro_vehiculo != null){
                 $status = 'Programado';
            }
            //
            // 3. Crear el Viaje ÚNICO
            $viaje = Viaje::create([
                'destino_ciudad' => $request->destino_ciudad,
                'fecha_salida' => $request->fecha_salida,
                'status' => $status,
                'chofer_id' => $request->chofer_id ?? 0,
                'vehiculo_id' => $request->vehiculo_id ?? 0,
                'cisterna' =>   $request->cisterna ?? null,
                'ayudante' => $request->ayudante ?? 0,
                'ayudante_id' => $request->ayudante ?? 0,
                'otro_chofer' => $request->otro_chofer ?? null,
                'otro_vehiculo' => $request->otro_vehiculo ?? null,
                'otro_ayudante' => $request->otro_ayudante?? null,
                'tipo' => $request->tipo ?? 2, // Tipo 1 para viajes con múltiples despachos
            ]);
          

            // 4. Crear los registros de DespachoViaje
            $cantidadDespachos = count($request->despachos);
            $totalLitros = 0;
            foreach ($request->despachos as $despachoData) {
                DespachoViaje::create([
                    'viaje_id' => $viaje->id,
                    'cliente_id' => $despachoData['cliente_id'] ?? null,
                    'otro_cliente' => $despachoData['otro_cliente'] ?? null,
                    'litros' => $despachoData['litros'],
                    'observacion' => $despachoData['observacion'] ?? null,
                    
                ]);
                $clienteId=0;
                $clienteNombre=$despachoData['otro_cliente'] ?? 'Cliente Desconocido';
                if(isset($despachoData['cliente_id'])&&!is_null($despachoData['cliente_id'])){
                    $clienteId = $despachoData['cliente_id'];
                    $clienteNombre = Cliente::find($clienteId)->nombre;
                
                    $pedido=Pedido::create([
                        'cliente_id' => $clienteId, // Usar el cliente seleccionado
                        'deposito_id' => 6, // Ya no se asigna un depósito específico
                        'chofer_id' => $request->chofer_id ?? 0,
                        'vehiculo_id' => $request->vehiculo_id ?? 0,
                        'cantidad_solicitada' => $despachoData['litros'],
                        'observaciones' => 'Pedido generado desde la planificacion: '.$clienteNombre,
                        'estado' => 'aprobado',
                        'fecha_solicitud' => $request->fecha_salida,
                    ]);
                }

                
               // $actual= MovimientoCombustible::getSaldoActualByDeposito(6);
                //  $movimiento = new MovimientoCombustible();
                // $movimiento->created_at = $request->fecha_salida;
                // $movimiento->tipo_movimiento = 'salida';
                // $movimiento->deposito_id = 6;
                // $movimiento->cliente_id = $clienteId;
                // $movimiento->vehiculo_id = $request->vehiculo_id;
                // $movimiento->cantidad_litros = $despachoData['litros'];
                // $movimiento->observaciones = 'Despacho a Cliente '.$clienteNombre.' desde la planificacion.';
                // $movimiento->cant_inicial= $actual;
                // $movimiento->cant_final= $actual - $despachoData['litros'];
                // $movimiento->save();



                $totalLitros += $despachoData['litros'];
            }
            $data=[
                    'viaje_id' => $viaje->id,
                    'cliente_id' => $despachoData['cliente_id'] ?? null,
                    'otro_cliente' => $despachoData['otro_cliente'] ?? null,
                    'litros' => $despachoData['litros'],
                    'total_litros' => $totalLitros
                ];

                $producto=Producto::find($request->tipo);
                $producto->stock-=$totalLitros;
                $producto->save();

            // 5. Generar el Cuadro de Viáticos automáticamente (con correcciones y desglose)
            $this->generarCuadroViaticos($viaje, $tabulador, $cantidadDespachos);
            
            DB::commit();

            return redirect()->route('viajes.viaticos.edit', $viaje->id)
                             ->with('success', 'Viaje creado con múltiples despachos y cuadro de viáticos generado. Pendiente de asignación de Chofer y Vehículo.');
        
        } catch (\Exception $e) {
            DB::rollBack();
            // El log ahora mostrará el mensaje de error completo
            Log::error('Error creando Viaje con Despachos: ' . $e->getMessage()); 
            return back()->withInput()->with('error', 'Error del servidor al crear el viaje. Intente nuevamente. Detalles: ' . $e->getMessage());
        }
    }

    /**
     * Muestra la vista de edición del cuadro de viáticos para el Coordinador Administrativo.
     * @param int $viajeId
     */
    public function editViaticos($viajeId)
    {
        // 1. Autenticación y Autorización (Perfil Coordinador Administrativo)
        if (!Auth::user()->canAccess('update', 8)) { // Asumiendo que usa Spatie/Roles o similar
            abort(403, 'Acceso no autorizado.');
        }

        $viaje = Viaje::with('viaticos')->findOrFail($viajeId);
        
        return view('viajes.edit_viaticos', compact('viaje'));
    }

    /**
     * Guarda los ajustes del cuadro de viáticos.
     */
    public function updateViaticos(Request $request, $viajeId)
    {
        // 1. Autorización (Mismo chequeo de perfil)
        if (!Auth::user()->canAccess('update', 8)) {
            abort(403, 'Acceso no autorizado.');
        }

        $viaje = Viaje::findOrFail($viajeId);
        if($viaje->chofer_id != null){
            $viaje->status = 'Programado';
            $viaje->save();
        }
        $adminId = Auth::id();
        $ajustes = $request->input('ajustes', []);

        foreach ($ajustes as $viaticoId => $montoAjustado) {
            $viatico = ViaticoViaje::where('id', $viaticoId)
                                    ->where('viaje_id', $viajeId)
                                    ->where('es_editable', true) // Solo actualiza los conceptos editables
                                    ->first();
            
            if ($viatico) {
                $viatico->monto_ajustado = $montoAjustado;
                $viatico->ajustado_por = $adminId;
                $viatico->save();
            }
        }

        // 2. Opcional: Actualizar el estado del viaje si se completaron los viáticos
        // $viaje->status = 'VIATICOS_APROBADOS';
        // $viaje->save();

        return redirect()->route('viajes.list');
    }

    
    public function reportsIndex()
    {
        // Cargar datos para los filtros
        $choferes = User::where('id_perfil', 4)->get(['id', 'name']);
        $ciudades = Viaje::distinct()->pluck('destino_ciudad');

        return view('viajes.reports_index', compact('choferes', 'ciudades'));
    }

    public function printGuiaDistribucion($viajeId)
    {
        // Asegurarse de cargar las relaciones necesarias (despachos, cliente, vehículo, conductor)
        $viaje = Viaje::with(['despachos.cliente', 'vehiculo', 'chofer.persona','producto'])
            ->findOrFail($viajeId);
        
        
        $guia = Guia::where('viaje_id', $viajeId)->with('cliente','buqueDet')->first();
        
        if(!$guia){ 
            $guia = new Guia();
            $guia->numero_guia = Guia::max('numero_guia') + 1;
            $guia->viaje_id = $viajeId;
            $guia->cliente = $viaje->despachos->first()->cliente ? $viaje->despachos->first()->cliente->nombre : $viaje->despachos->first()->otro_cliente;
            $guia->rif = $viaje->despachos->first()->cliente ? $viaje->despachos->first()->cliente->rif : 'N/A';
            //$guia->fecha_emision = now();
            $guia->ruta = $viaje->destino_ciudad;
            $guia->direccion = $viaje->despachos->first()->cliente ? $viaje->despachos->first()->cliente->direccion : 'N/A';
            //$guia->buque = $viaje->vehiculo ? $viaje->vehiculo->placa : 'N/A';
            $guia->unidad = $viaje->vehiculo ? $viaje->vehiculo->flota : 'N/A';
            $guia->cisterna = $viaje->cisterna ?? 'N/A';
            $guia->conductor = $viaje->chofer ? $viaje->chofer->persona->nombre : 'N/A';
            $guia->cedula = $viaje->chofer ? $viaje->chofer->persona->dni : 'N/A';
            $guia->cantidad = $viaje->despachos->sum('litros');
            $guia->producto = $viaje->producto->nombre ?? 'MARINE GASOIL M.G.O'; // Ajustar según el producto real
            $guia->cliente_id = $viaje->despachos->first()->cliente_id ?? null;
            $guia->save();
        }

        // 1. Calculamos el total consolidado de litros del viaje
        $totalLitrosConsolidado = $guia->cantidad > 0 ? $guia->cantidad : $viaje->despachos->sum('litros');

        // 2. Calculamos las Toneladas Métricas (TM) usando dinámicamente la función del modelo Producto
        if ($viaje->producto) {
            // Utiliza el método de conversión del modelo (ej: divide los litros entre los litros_tm del producto)
            $totalTmConsolidado = round($viaje->producto->tmPorLitros($totalLitrosConsolidado), 2);
        } else {
            // Fallback de seguridad por si el viaje no tuviera un producto vinculado
            $totalTmConsolidado = round($totalLitrosConsolidado * 0.85 / 1000, 2);
        }

        // Si no hay despachos, o si la data es insuficiente, puedes redirigir o mostrar un error
        if ($viaje->despachos->isEmpty()) {
            dd('El viaje no tiene despachos asociados.');
            abort(404, 'El viaje no tiene despachos asociados.');
        }
        
        return view('cotizaciones_bunkering.gestion', compact('viaje', 'guia', 'totalTmConsolidado', 'totalLitrosConsolidado'));
    }

    /**
     * Procesa la solicitud de reporte y devuelve los datos filtrados.
     */
    public function generateReport(Request $request)
    {
        $request->validate([
            'fecha_inicio' => 'nullable|date',
            'fecha_fin' => 'nullable|date|after_or_equal:fecha_inicio',
            'chofer_id' => 'nullable|exists:users,id',
            'destino_ciudad' => 'nullable|string',
            'status' => 'nullable|string',
        ]);

        $query = Viaje::with(['chofer', 'viaticos']);

        // Aplicar filtros dinámicos
        if ($request->fecha_inicio) {
            $query->whereDate('created_at', '>=', $request->fecha_inicio);
        }
        if ($request->fecha_fin) {
            $query->whereDate('created_at', '<=', $request->fecha_fin);
        }
        if ($request->chofer_id) {
            $query->where('chofer_id', $request->chofer_id);
        }
        if ($request->destino_ciudad) {
            $query->where('destino_ciudad', $request->destino_ciudad);
        }
        if ($request->status) {
            $query->where('status', $request->status);
        }

        $viajes_reporte = $query->get();

        // Calcular el Gran Total de Viáticos
        $granTotalViaticos = $viajes_reporte->sum(function($viaje) {
            return $viaje->viaticos->sum(function($viatico) {
                // Usar el monto ajustado si existe, sino usar el monto base
                $monto = $viatico->monto_ajustado ?? $viatico->monto_base;
                return $monto * $viatico->cantidad;
            });
        });

        // Cargar datos para mantener los filtros
        $choferes = User::where('id_perfil', 4)->get(['id', 'name']);
        $ciudades = Viaje::distinct()->pluck('destino_ciudad');

        return view('viajes.reports_index', [
            'viajes_reporte' => $viajes_reporte,
            'granTotalViaticos' => $granTotalViaticos,
            'choferes' => $choferes,
            'ciudades' => $ciudades,
            'filtros' => $request->all(), // Devolver los filtros aplicados
        ]);
    }

      public function tabuladorIndex()
    {
        // Se carga todo el tabulador para la edición en línea
        $tabulador = TabuladorViatico::orderBy('destino')->get();
        $parametro = Parametro::where('clave','TARIFAS_VIATICOS')->first();
      
        $parametros = $parametro->valor['content'];
        
         // Convertir valores numéricos a float
        return view('viajes.tabulador', compact('tabulador', 'parametros'));
    }

    /**
     * Procesa la solicitud de edición en línea del Tabulador de Viáticos.
     */
    public function tabuladorUpdate(Request $request)
    {
        // Validar que la solicitud contenga los datos esperados
        $validated = $request->validate([
            'id' => 'required|exists:tabulador_viaticos,id',
            'field' => 'required|string', // Nombre del campo a editar
            'value' => 'nullable|numeric|min:0', // El nuevo valor
        ]);

        // Mapeo para seguridad: asegurar que solo se editen campos de tarifas
        $allowedFields = [
            'pago_chofer_ejecutivo', 'pago_chofer', 'pago_ayudante', 
            'viatico_desayuno', 'viatico_almuerzo', 'viatico_cena', 'costo_pernocta', 'peajes'
        ];

        $field = $validated['field'];
        $value = $validated['value'] ?? 0;

        if (!in_array($field, $allowedFields)) {
            return response()->json(['success' => false, 'message' => 'Campo no editable.'], 403);
        }
        
        // Ejecutar la actualización
        try {
            $tabulador = TabuladorViatico::find($validated['id']);
            $tabulador->{$field} = $value;
            $tabulador->save();

            return response()->json(['success' => true, 'message' => 'Actualización exitosa.', 'new_value' => number_format($value, 2)], 200);

        } catch (\Exception $e) {
            \Log::error('Error actualizando tabulador: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Error de servidor al guardar.'], 500);
        }
    }


     public function parametrosUpdate(Request $request)
    {
        // Validar que la solicitud contenga los datos esperados
        $validated = $request->validate([
            'id' => 'required|exists:parametros,id',
            'field' => 'required|string', // Nombre del campo a editar
            'value' => 'nullable|numeric|min:0', // El nuevo valor
        ]);

        // Mapeo para seguridad: asegurar que solo se editen campos de tarifas
        $allowedFields = ['peaje', 'desayuno', 'almuerzo'];
        $field = $validated['field'];
        $value = $validated['value'] ?? 0;

        if (!in_array($field, $allowedFields)) {
            return response()->json(['success' => false, 'message' => 'Campo no editable.'], 403);
        }
        
        // Ejecutar la actualización
        try {
            $parametro = Parametro::find($validated['id']);
            $parametro->valor = $value;
            $parametro->save();

            return response()->json(['success' => true, 'message' => 'Actualización exitosa.', 'new_value' => number_format($value, 2)], 200);

        } catch (\Exception $e) {
            Log::error('Error actualizando tabulador: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Error de servidor al guardar.'], 500);
        }
    }

     public function resumenProgramacion($id = null)
    {
        $user= Auth::user();
        $persona= Persona::find($user->id_persona);
        
        // 1. Inicializa la query builder
        $query = Viaje::with(['chofer.persona', 'ayudante_chofer.persona', 'vehiculo', 'despachos.cliente', 'viaticos']);

        // Excluir cancelados
        $query->where('status', '!=', 'CANCELADO');

        // 2. Aplica la lógica condicional de tu preferencia
        if ($id != null) {
            // Filtrar por ID específico
            $query->where('id', $id);
        } else {
            // Filtrar por fecha de salida igual a hoy (hora de Caracas)
            $query->whereDate('fecha_salida', Carbon::now()->toDateString());
        }
        
        // 3. Ejecuta la consulta
        $viajes = $query->get();
       
        // Calcular el total de viáticos presupuestados/pendientes
        $totalViaticosPresupuestados = $viajes->flatMap(function($viaje) {
            return $viaje->viaticos->pluck('monto');
        })->sum();
        
        return view('viajes.resumen_programacion', compact('viajes','id', 'totalViaticosPresupuestados','user','persona'));
    }

    public function edit($id)
{
    $viaje = Viaje::findOrFail($id);
         $choferes = Chofer::with('persona')->get();
        $vehiculos = Vehiculo::where('estatus', 1)->where('es_flota',true)->get(['id', 'placa', 'flota']);
        $destino = TabuladorViatico::orderBy('destino')->pluck('destino')->unique();
        $clientes = Cliente::where('status',1)->orderBy('nombre', 'asc')->get(['id','nombre','alias']);
        
        
    return view('viajes.edit', compact('viaje','choferes','vehiculos','destino','clientes'));
}

/**
 * Actualiza el viaje especificado en la base de datos.
 *
 * @param  \Illuminate\Http\Request  $request
 * @param  int  $id
 * @return \Illuminate\Http\RedirectResponse
 */
public function update(Request $request, $id)
{
    // 1. Validar los datos del formulario
    $request->validate([
        'destino_ciudad' => 'required|string|max:100',
        'fecha_salida' => 'required|date',
        'status' => 'required|in:PENDIENTE_ASIGNACION,PENDIENTE_VIATICOS,EN_CURSO,FINALIZADO,CANCELADO',
        // Añadir reglas de validación para Chofer, Vehículo, etc., si se editan
    ]);

    // 2. Encontrar el viaje y actualizar
    $viaje = Viaje::findOrFail($id);
    
    $viaje->destino_ciudad = $request->input('destino_ciudad');
    $viaje->fecha_salida = $request->input('fecha_salida');
    $viaje->status = $request->input('status');
    // $viaje->chofer_id = $request->input('chofer_id'); // Ejemplo de campo adicional
    
    $viaje->save();

    // 3. Redirigir de vuelta a la vista de detalle con un mensaje de éxito
    return redirect()->route('viaje.show', $viaje->id)
                     ->with('success', '¡El viaje ha sido actualizado con éxito!');
}

    // En ViajesController.php
    public function calendar()
    {

       // 1. Consulta con las relaciones necesarias para el calendario
        $query = Viaje::with(['chofer.persona', 'ayudante.persona', 'vehiculo', 'despachos.cliente', 'viaticos']);
        $query->where('status', '!=', 'CANCELADO');
        
        $viajes = $query->get();
        
        // 2. Transformación de la colección al formato JavaScript requerido
        $viajesData = $viajes->map(function ($viaje) {
            
            // Lógica de duración: 1 día por defecto, 2 días si hay viático con pernocta
            $duracionDias = 1;
            
            // Buscar si existe al menos un viático con pernocta (asumo que pernocta es un campo numérico/booleano en ViaticoViaje)
            // Asumo que la relación es $viaje->viaticos y que el campo de pernocta es 'monto_pernocta' o similar.
            // Si el campo es 'monto_pernocta' (monto > 0) o 'pernocta' (booleano true), se aplica la duración de 2 días.
            // Ajusta el campo y la condición si 'pernocta' tiene un nombre diferente en tu modelo ViaticoViaje.
            $tienePernocta = $viaje->viaticos->contains(function ($viatico) {
                // Ajusta 'monto_pernocta' al nombre real del campo en ViaticoViaje
                return isset($viatico->monto_pernocta) && $viatico->monto_pernocta > 0;
            });
            
            if ($tienePernocta) {
                $duracionDias = 2;
            }

            
            // Calcular fecha final (FullCalendar usa end de forma NO inclusiva)
            // Añadir $duracionDias días a la fecha de salida.
            $fechaFin = date('Y-m-d', strtotime("+$duracionDias day", strtotime($viaje->fecha_salida)));
            
            return [
                'id' => $viaje->id,
                'destino' => $viaje->destino_ciudad,
                'cliente' => $viaje->despachos->first()->cliente->nombre ?? $viaje->despachos->first()->otro_cliente ?? 'Cliente Desconocido',
                'chofer' => $viaje->chofer->persona->nombre ?? $viaje->otro_chofer ?? 'Sin Asignar',
                'ayudante' => $viaje->ayudante_chofer->persona->nombre ?? $viaje->otro_ayudante ?? 'Sin Asignar',
                'vehiculo' => $viaje->vehiculo->flota ?? $viaje->otro_vehiculo ?? 'Sin Asignar',
                'placa' => $viaje->vehiculo->placa ?? $viaje->otro_vehiculo ?? 'Sin Asignar',
                'status' => $viaje->status,
                'fecha_salida' => $viaje->fecha_salida,
                'duracion_dias' => $duracionDias,
                'despachos'=> $viaje->despachos->map(function($despacho) {
                    return [
                        'cliente' => $despacho->cliente->nombre ?? $despacho->otro_cliente ?? 'Cliente Desconocido',
                        'litros' => $despacho->litros,
                    ];
                }),
                // Campo extra para FullCalendar (usado en la vista)
                'fecha_fin_calendario' => $fechaFin,
            ];
        });

        //dd($viajesData);
        return view('viajes.calendario', [
            'viajesDataJson' => $viajesData->toJson()
        ]);
    }

    /**
     * API: Obtener datos del calendario de viajes (para Flutter)
     */
    public function getCalendarioApi(Request $request,$api=false)
    {
        try {
            // Consulta con las relaciones necesarias
            $query = Viaje::with(['chofer.persona', 'ayudante_chofer.persona', 'vehiculo', 'despachos.cliente', 'viaticos']);
            
            // Filtrar por rango de fechas si se proporciona
            if ($request->has('fecha_inicio')) {
                $query->whereDate('fecha_salida', '>=', $request->fecha_inicio);
            }else{
                if($api){
                    $query->whereDate('fecha_salida', '>=' ,date('Y-m-d'));
            
                }
            }
            
            if ($request->has('fecha_fin')) {
                $query->whereDate('fecha_salida', '<=', $request->fecha_fin);
            }
            
            // Excluir cancelados
            $query->where('status', '!=', 'CANCELADO');
            
            $viajes = $query->orderBy('fecha_salida', 'asc')->get();
            
            // Transformar al formato para la app
            $viajesData = $viajes->map(function ($viaje) {
                // Calcular total de litros
                $totalLitros = $viaje->despachos->sum('litros');
                
                // Verificar si tiene pernocta
                $tienePernocta = $viaje->viaticos->contains(function ($viatico) {
                    return stripos($viatico->concepto, 'pernocta') !== false && 
                           ($viatico->monto_ajustado ?? $viatico->monto_base) > 0;
                });
                
                $duracionDias = $tienePernocta ? 2 : 1;
                
                return [
                    'id' => $viaje->id,
                    'destino_ciudad' => $viaje->destino_ciudad,
                    'fecha_salida' => $viaje->fecha_salida,
                    'status' => $viaje->status,
                    'duracion_dias' => $duracionDias,
                    'total_litros' => $totalLitros,
                    
                    // Información del chofer
                    'chofer' => [
                        'id' => $viaje->chofer_id,
                        'nombre' => $viaje->chofer->persona->nombre ?? 'PENDIENTE',
                    ],
                    
                    // Información del ayudante
                    'ayudante' => $viaje->ayudante ? [
                        'id' => $viaje->ayudante,
                        'nombre' => $viaje->ayudante_chofer->persona->nombre ?? 'N/A',
                    ] : null,
                    
                    // Información del vehículo
                    'vehiculo' => [
                        'id' => $viaje->vehiculo_id,
                        'flota' => $viaje->vehiculo->flota ?? 'PENDIENTE',
                        'placa' => $viaje->vehiculo->placa ?? 'N/A',
                    ],
                    
                    // Despachos
                    'despachos' => $viaje->despachos->map(function($despacho) {
                        return [
                            'id' => $despacho->id,
                            'cliente_id' => $despacho->cliente_id,
                            'cliente_nombre' => $despacho->cliente->nombre ?? $despacho->otro_cliente ?? 'Cliente Desconocido',
                            'litros' => $despacho->litros,
                        ];
                    }),
                    
                    // Información adicional
                    'custodia_count' => $viaje->custodia_count ?? 0,
                    'has_viatico' => $viaje->has_viatico ?? false,
                ];
            });
            
            return response()->json([
                'success' => true,
                'viajes' => $viajesData,
            ], 200);
            
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al obtener calendario de viajes',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
 * Actualiza un campo específico del modelo Viaje mediante petición AJAX.
 *
 * @param  \Illuminate\Http\Request  $request
 * @param  int  $id (ID del Viaje)
 * @return \Illuminate\Http\JsonResponse
 */
public function updateField(Request $request, $id)
{
    // 1. Validación de campos (solo los que esperamos que se actualicen)
    $request->validate([
        'field' => 'required|string',
        'value' => 'nullable',
    ]);

    $viaje = Viaje::findOrFail($id);
    $field = $request->input('field');
    $value = $request->input('value');
    $allowedFields = ['destino_ciudad', 'fecha_salida', 'chofer_id', 'ayudante', 'vehiculo_id', 'status'];

    if (!in_array($field, $allowedFields)) {
        return response()->json(['message' => 'Campo no permitido para actualización.', 'status' => 'error'], 403);
    }
    
    // 2. Actualización
    try {
        // Manejar el caso especial del ayudante (si el campo de la BD es 'ayudante_id')
        if ($field === 'ayudante') {
            $field = 'ayudante'; 
        }

        // Si el valor es nulo (ej. si se selecciona "Seleccione el ayudante"), guardamos null
        $viaje->{$field} = empty($value) ? null : $value;
        $viaje->save();
        
        return response()->json(['message' => 'Viaje actualizado.', 'status' => 'success'], 200);

    } catch (\Exception $e) {
        Log::error("Error AJAX al actualizar viaje #{$id} ({$field}): " . $e->getMessage());
        return response()->json(['message' => 'Error de servidor al guardar el cambio.', 'status' => 'error'], 500);
    }
}


/**
 * Actualiza un campo específico de un Despacho mediante petición AJAX.
 *
 * @param  \Illuminate\Http\Request  $request
 * @param  int  $viajeId (No usado, pero puede ser útil para logs)
 * @param  int  $despachoId
 * @return \Illuminate\Http\JsonResponse
 */
public function updateDespacho(Request $request, $viajeId, $despachoId)
{
    $request->validate([
        'field' => 'required|string|in:litros,cliente_id,otro_cliente', // Solo permitir litros o cliente
        'value' => 'nullable',
    ]);

    $despacho = DespachoViaje::findOrFail($despachoId);
    $field = $request->input('field');
    $value = $request->input('value');
    
    try {
        if ($field === 'cliente_id') {
            
            if (empty($value)) {
                // Si el valor es null/vacío, se asume que se está eliminando el cliente registrado
                // y se apunta a 'otro_cliente' (un campo que debe ser un string).
                // NOTA: Esto requiere que el campo 'otro_cliente' en el formulario sea editable 
                // cuando 'cliente_id' es null.
                $despacho->cliente_id = null;
                // Dejamos 'otro_cliente' vacío o lo manejas con otra entrada en el formulario
                $despacho->otro_cliente = $value; 
            } else {
                // Si se selecciona un Cliente de la lista (ID), cliente_id se establece
                $despacho->cliente_id = (int)$value;
                $despacho->otro_cliente = null; // Limpiar el campo de texto si se usa la lista
            }
            
        } elseif ($field === 'litros') {
            // Asegurarse de que sea un número válido
            $despacho->litros = max(0, (float)$value);
        }

        $despacho->save();
        
        // Devolver el nuevo total de litros para actualizar el pie de la tabla
        $totalLitros = $despacho->viaje->despachos->sum('litros');

        return response()->json([
            'message' => 'Despacho actualizado.', 
            'status' => 'success',
            'total_litros' => number_format($totalLitros, 2)
        ], 200);

    } catch (\Exception $e) {
        Log::error("Error AJAX al actualizar despacho #{$despachoId}: " . $e->getMessage());
        return response()->json(['message' => 'Error de servidor al guardar el cambio.', 'status' => 'error'], 500);
    }
}

public function destroy($id)
{
    $viaje = Viaje::with('despachos.cliente')->findOrFail($id);

    try {
        DB::beginTransaction();

        $despachos = $viaje->despachos;
        $conteo = $despachos->count();
        $idp=!is_null($viaje->tipo) ? $viaje->tipo: 1;
        $producto=Producto::find($idp);
            
        // 1. REVERSAR SALDOS: Si el despacho afectó cuentas, se devuelve aquí
        foreach ($despachos as $despacho) {
            if ($despacho->cliente) {
                // Ejemplo: Si manejas prepago o cupos por litros
                 $despacho->cliente->increment('disponible', $despacho->litros);
                 $producto->increment('stock', $despacho->litros);
            }
        }

        if(!is_null($viaje->litros)){
            $producto->decrement('stock', $viaje->litros);
        }

        // 2. Eliminar despachos y luego el viaje
        $viaje->despachos()->delete(); 
        $viaje->delete();

        DB::commit();

        return redirect()->route('viajes.list')
            ->with('success', "Viaje #{$id} eliminado. Se reversaron {$conteo} despachos y sus saldos asociados.");

    } catch (\Exception $e) {
        DB::rollBack();
        Log::error("Error crítico en eliminación Viaje #{$id}: " . $e->getMessage()); 
        return redirect()->route('viajes.list')
            ->with('error', "No se pudo eliminar el viaje. El sistema protegió la integridad de los datos.");
    }
}

public function showBoleta($id)
{
    $guia= Guia::findOrFail($id);
    $buque = Buques::where('nombre', $guia->buque)->first();
    if ($buque) {
        $guia->imo = $buque->imo;
        $guia->bandera = $buque->bandera;
    } else {
        $guia->imo = 'N/A';
        $guia->bandera = 'N/A';
    }   
    return view('combustible.boleta', compact('guia'));
}

public function showNominacion($id)
{
    $guia= Guia::findOrFail($id);
    $buque = Buques::where('nombre', $guia->buque)->first();
    if ($buque) {
        $guia->imo = $buque->imo;
        $guia->bandera = $buque->bandera;
    } else {
        $guia->imo = 'N/A';
        $guia->bandera = 'N/A';
    }
    return view('combustible.nominacion', compact('guia'));
}
    

       // En App\Http\Controllers\ViajeController.php

public function updateGuiaData(Request $request, $viajeId)
{
    $viaje = Viaje::findOrFail($viajeId);
    $guia = Guia::where('viaje_id', $viajeId)->first();
    $field = $request->input('field');
    $value = $request->input('value');
    // Validamos solo lo que viene en el request (edición parcial)
    $data = $request->validate([
        'cliente_id'    => 'nullable|exists:clientes,id',
        'vehiculo_id'   => 'nullable|exists:vehiculos,id',
        'cisterna_id'   => 'nullable|exists:vehiculos,id',
        'buque'         => 'nullable|string|max:100',
        'destino'       => 'nullable|string|max:255',
        'precintos'     => 'nullable|string|max:255',
        'ruta'          => 'nullable|string|max:255',
        'cliente'       => 'nullable|string|max:255',
        'rif'           => 'nullable|string|max:255',
        'chuto'        => 'nullable|string|max:255',
        'cisterna'      => 'nullable|string|max:255',
        'conductor'     => 'nullable|string|max:255',
        'cedula'        => 'nullable|string|max:255',
        'cantidad'      => 'nullable|numeric|min:0',
        'producto'      => 'nullable|string|max:255',
        
    ]);

    // Actualizamos el viaje
   
    if ($field === 'cliente_full_update') {
        // Buscamos por nombre, si no existe lo creamos con los datos que vinieron
        $cliente = Cliente::firstOrCreate(
            ['nombre' => $value['nombre']],
            ['rif' => $value['rif'], 'direccion' => $value['direccion']]
        );
        $guia->update(['nombre' => $value['nombre']],
            ['rif' => $value['rif'], 'direccion' => $value['direccion']]);
       // $viaje->despachos()->update(['cliente_id' => $cliente->id]);
    }else if ($field === 'vessel_full_update') {
        // 1. Buscamos o creamos el buque para ese cliente
    
        $buque = Buques::updateOrCreate(
            [
                'nombre' => $value['nombre'],
                'cliente_id' => $value['cliente_id']
            ],
            [
                'imo' => $value['imo'],
                'bandera' => $value['bandera']
            ]
        );

        // 2. Asociamos el buque al viaje actual
        $viaje->update(['buque_id' => $buque->id]);
        
        return response()->json(['success' => true]);
    }else {
        $guia->update([$field => $value]);
    }
    

    return response()->json([
        'success' => true,
        'message' => 'Dato actualizado automáticamente'
    ]);
}

    public function createMGO()
    {
       $clientes = Cliente::where('tipo', 'like', '%MGO%')->orderBy('nombre', 'asc')
            ->get(['id', 'nombre', 'rif', 'direccion', 'email as correo', 'telefono', 'contacto as representante', 'alias']);

        // 2. Extraer los RIFs de la colección en memoria (Sin ir a la base de datos de nuevo)
        $rifsExistentes = $clientes->pluck('rif')->toArray();

        // 3. Obtener Clientes de Captación filtrando por los RIFs que NO están en el array
        $clientesC = CaptacionCliente::where('tipo_cliente', 'like', '%MGO%')
            ->whereNotIn('rif', $rifsExistentes)
            ->select('id', 'razon_social as nombre', 'rif', 'direccion', 'correo', 'telefono', 'representante')->orderBy('nombre', 'asc')
            ->get(); //$clientes= $clientesC->merge($clientesD);
        $destinos = TabuladorViatico::where('tipo_viaje', 'like', '%MGO%')->with('muelles')->orderBy('destino')->get();
        $buques = Buques::all();
        $muelles = Muelles::all();
        $vehiculos = Vehiculo::all();
        $choferes = Chofer::with('persona')->get();
        
         // Obtener los vehículos tipo cisterna (asumiendo que tipo = 2)
        $cisternas = Vehiculo::where('tipo', 2)->get();
        return view('viajes.createmgo', compact('clientes', 'clientesC','destinos', 'buques', 'muelles', 'vehiculos', 'cisternas', 'choferes'));
    }

    public function getMuellesPorDestino($id)
    {
        try {
            // Buscamos los muelles donde la ubicación coincida con el ID del destino
            $muelles = Muelles::where('ubicacion', $id)
                        ->select('id', 'nombre')
                        ->orderBy('nombre', 'asc')
                        ->get();

            return response()->json($muelles);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Error al cargar muelles'], 500);
        }
    }

    public function getBuquesPorCliente($id)
    {
        try {
            // Buscamos los muelles donde la ubicación coincida con el ID del destino
            $buques = Buques::where('cliente_id', $id)
                        ->select('id', 'nombre', 'imo', 'bandera')
                        ->orderBy('nombre', 'asc')
                        ->get();

            return response()->json($buques);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Error al cargar buques'], 500);
        }
    }
    public function getClientes($id, $tipo)
    {
        try {
            if($tipo==1){
            $cliente = Cliente::where('id', $id)->orderBy('nombre')
                        ->select('id', 'nombre', 'rif', 'direccion', 'contacto', 'telefono', 'email')
                        ->first();
            }else{
                $cliente= CaptacionCliente::where('id', $id)->orderBy('razon_social')
                        ->select('id', 'razon_social as nombre', 'rif', 'direccion', 'representante as contacto', 'telefono', 'correo as email')
                        ->first();
            }   
            return response()->json($cliente);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Error al cargar cliente'], 500);
        }
    }


    public function storeMGO(Request $request) {
    
        try {
            DB::beginTransaction();
        $destino = TabuladorViatico::find($request->destino_ciudad);
        $muelle = Muelles::find($request->muelle_id);

        // 1. Cliente: Si no viene ID, crear o actualizar por RIF
    
        $status = 'Programado';
            //
            // 3. Crear el Viaje ÚNICO
            $viaje = Viaje::create([
                'destino_ciudad' => $destino->destino,
                'fecha_salida' => $request->fecha_salida,
                'status' => $status,
                'chofer_id' => $request->chofer_id ?? 0,
                'vehiculo_id' => $request->vehiculo_id ?? 0,
                'cisterna' => $request->cisterna ?? 0,
                'ayudante' => $request->ayudante ?? 0,
                'ayudante_id' => $request->ayudante ?? 0,
                'otro_chofer' => $request->otro_chofer_id ?? null,
                'otro_vehiculo' => $request->otro_vehiculo_id ?? null,
                'otro_ayudante' => $request->otro_ayudante_id ?? null,
                'tipo' => 1, // Tipo 1 para viajes con múltiples despachos
            ]);

          
            // 4. Crear los registros de DespachoViaje
            $cantidadDespachos = count($request->despachos);
            $totalLitros = 0;
            foreach ($request->despachos as $despachoData) {



                    if(is_null($despachoData['cliente_id'])){
                            $cliente = Cliente::updateOrCreate(
                                ['rif' => $despachoData['cliente_rif']],
                                [
                                    'nombre' => $despachoData['cliente_nombre'],
                                    'direccion' => $despachoData['cliente_direccion'],
                                    'contacto' => $despachoData['contacto_nombre'],
                                    'telefono' => $despachoData['contacto_telefono'],
                                    'email' => $despachoData['contacto_email'],
                                    'tipo_cliente' => 'MGO'
                                ]
                            );
                            $clientecap= CaptacionCliente::create(
                                ['cliente_id' => $cliente->id],
                                [
                                    'rif' => $cliente->rif,
                                    'razon_social' => $cliente->nombre,
                                    'direccion' => $cliente->direccion,
                                    'representante' => $cliente->contacto,
                                    'telefono' => $cliente->telefono,
                                    'correo' => $cliente->email,
                                    'tipo_cliente' => 'MGO',
                                    'solicitados' => $despachoData['litros'] ?? 0,
                                    'estatus' => 'registro_inicial'
                                ]
                            );
                        }else{
                            $cliente= Cliente::where('rif', $despachoData['cliente_rif'])->first();
                            if(!$cliente){
                                $cliente= CaptacionCliente::where('rif', $despachoData['cliente_rif'])->first();
                                $cliente->id=null;
                                $cliente->contacto= $cliente->representante;
                                $cliente->email = $cliente->correo;
                                $cliente->nombre= $cliente->razon_social;
                            }
                        }
                        

                        // 2. Buque: Si no viene ID, crear para este cliente
                        if(is_null($despachoData['buque_id'])){
                            $buque = Buques::create(
                                [
                                    'nombre' => $despachoData['buque_nombre'],
                                    'cliente_id' => $cliente->id,
                                    'imo' => $despachoData['buque_imo'],
                                    'bandera' => $despachoData['buque_bandera']
                                ]
                            );
                        }else{
                            $buque= Buques::find($despachoData['buque_id']);
                        }   
                        



                DespachoViaje::create([
                    'viaje_id' => $viaje->id,
                    'cliente_id' => $despachoData['cliente_id'] ?? null,
                    'otro_cliente' => is_null($cliente->id) ? $despachoData['cliente_nombre'] : null,
                    'litros' => $despachoData['litros'],
                    'observacion' => $despachoData['observacion'] ?? null,
                ]);
                
                
                $guia = new Guia();
                $guia->numero_guia = Guia::max('numero_guia') + 1;
                $guia->viaje_id = $viaje->id;
                $guia->cliente = $cliente->nombre;
                $guia->rif = $cliente->rif;
                //$guia->fecha_emision = now();
                $guia->ruta = $destino->destino;
                $guia->contacto = $cliente->contacto ?? 'N/A';
                $guia->telefono = $cliente->telefono ?? 'N/A';
                $guia->email = $cliente->email ?? 'N/A';
                $guia->direccion = $cliente->direccion ?? 'N/A';
                //$guia->buque = $viaje->vehiculo ? $viaje->vehiculo->placa : 'N/A';
                $guia->unidad = $viaje->vehiculo ? $viaje->vehiculo->flota : 'N/A';
                $guia->cisterna = $viaje->cisterna ?? 'N/A';
                $guia->muelle = $muelle->nombre;
                $guia->muelle_id = $muelle->id ?? null;
                $guia->buque = $buque->nombre;
                $guia->buque_id = $buque->id;
                $guia->conductor = $viaje->chofer ? $viaje->chofer->persona->nombre : 'N/A';
                $guia->cedula = $viaje->chofer ? $viaje->chofer->persona->dni : 'N/A';
                $guia->cantidad = $despachoData['litros'] ?? 0;
                $guia->producto = 'MARINE GASOIL M.G.O'; // Ajustar según el producto real
                $guia->observaciones = $despachoData['observacion'] ?? null;
                $guia->save();

                $totalLitros += $despachoData['litros'];
            }
            // $data=[
            //         'viaje_id' => $viaje->id,
            //         'cliente_id' => $despachoData['cliente_id'] ?? null,
            //         'otro_cliente' => $despachoData['otro_cliente'] ?? null,
            //         'litros' => $despachoData['litros'],
            //         'total_litros' => $totalLitros
            //     ];

            //     $producto=Producto::find($request->tipo);
            //     $producto->stock-=$totalLitros;
            //     $producto->save();

            //     if ($request->has('chofer_id') && $request->chofer_id !== null) {
            //     try {
            //         FcmNotificationService::sendPedidoAsignadoConductorNotification(
            //             $pedido->fresh(['cliente']),
            //             $request->chofer_id
            //         );
            //         Log::info("Notificación FCM enviada al conductor {$request->chofer_id} por asignación de pedido #{$pedido->id}");
            //     } catch (\Exception $e) {
            //         Log::error("Error enviando notificación FCM al conductor: " . $e->getMessage());
            //         // No fallar la operación principal por error en notificación
            //     }
            //}

                            // Crear el pedido (sin depósito específico)
            

                //  FcmNotificationService::enviarNotification(
                //         "Nuevo viaje creado a {$viaje->destino_ciudad} con {$cantidadDespachos} despachos. Total Litros: {$totalLitros}",  
                //         "Nuevo viaje creado a {$viaje->destino_ciudad} con {$cantidadDespachos} despachos. Total Litros: {$totalLitros}",
                //         $data
                //     );
            // 5. Generar el Cuadro de Viáticos automáticamente (con correcciones y desglose)
           
            $this->generarCuadroViaticos($viaje, $destino, $cantidadDespachos);


         
            DB::commit();
            return redirect()->route('viajes.index')->with('success', 'Planificación guardada exitosamente.');
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error al crear planificación MGO: ' . $e->getMessage());
            return redirect()->back()->withInput()->with('error', 'Error al guardar la planificación: ' . $e->getMessage());
        }
        
    }

    public function reporteDiario(Request $request, $fecha = null, $sedeId = 1)
{
    // Validar token de acceso si no está logueado (para llamadas del Cron/Bot)
    $tokenValido = config('services.reporte.internal_token');
    if (!auth()->check() && $request->get('token') !== $tokenValido) {
        abort(403, 'Acceso no autorizado');
    }

    // Determinar la fecha objetivo
    $fechaConsolidada = $request->input('fecha_inicio', $request->input('fecha', $fecha ?? now()->format('Y-m-d')));
    
    // Turno enviado o calculado por la hora actual
    $turno = $request->input('turno', now()->hour < 13 ? 'matutino' : 'vespertino');
    $nombreReporte = 'reporte_diario_comercial';

    // 3. Obtener el listado de fechas con reportes guardados (para habilitar únicamente en Flatpickr)
        $fechasDisponibles = ReporteHistorico::where('nombre_reporte', $nombreReporte)
            ->pluck('fecha')
            ->map(fn($f) => Carbon::parse($f)->format('Y-m-d'))
            ->unique()
            ->values()
            ->toArray();

        // 4. Determinar si la solicitud explícitamente pide un histórico
        $esHistorico = $request->boolean('historico') || $request->has('historico_id') || $request->has('fecha_inicio') || $request->has('fecha');
        
    return $this->procesarReporte(
        $request,
        'viajes.reporte_diario',
        $nombreReporte,
        $fechaConsolidada,
        $turno,
        function () use ($request, $fechaConsolidada, $sedeId) {
            
            // --- CÁLCULO DE DATA EN VIVO ---
            $fechaInicio = $request->filled('fecha_inicio') 
                ? Carbon::parse($request->fecha_inicio)->startOfDay() 
                : Carbon::parse($fechaConsolidada)->startOfDay();

            $fechaFin = $request->filled('fecha_fin') 
                ? Carbon::parse($request->fecha_fin)->endOfDay() 
                : Carbon::parse($fechaConsolidada)->addDays(2)->endOfDay();

            $viajesRaw = Viaje::with([
                    'vehiculo', 'chofer', 'producto', 'despachos.cliente', 
                    'cliente', 'cisternaAcoplada'
                ])
                ->whereBetween('fecha_salida', [$fechaInicio, $fechaFin])
                ->orderBy('fecha_salida', 'asc')
                ->get();

            $viajesDelDia = $viajesRaw->map(function($v) {
                $v->es_flete    = $v->tipo_planificacion == 3;
                $v->es_carga    = $v->tipo_planificacion == 4;
                $v->es_despacho = in_array($v->tipo_planificacion, [1, 2]);

                $v->destino_limpio = trim(str_ireplace(['FLETE', ' ->'], ['', ''], $v->destino_ciudad));
                $v->litros_totales = $v->es_despacho ? $v->despachos->sum('litros') : ($v->litros ?? 0);

                $clienteFinal = null;
                if (!$v->es_carga) {
                    $clienteFinal = $v->cliente ? ($v->cliente->alias ?? $v->cliente->nombre) : null;
                    if (!$clienteFinal && $v->despachos->isNotEmpty()) {
                        $conCliente = $v->despachos->whereNotNull('cliente_id')->first();
                        if ($conCliente && $conCliente->cliente) {
                            $clienteFinal = $conCliente->cliente->alias ?? $conCliente->cliente->nombre;
                        } else {
                            $conOtroCliente = $v->despachos->whereNotNull('otro_cliente')->first();
                            if ($conOtroCliente) {
                                $clienteFinal = $conOtroCliente->otro_cliente;
                            }
                        }
                    }
                    if (!$clienteFinal) {
                        $clienteFinal = $v->otro_cliente;
                    }
                }
                $v->cliente_reporte = $clienteFinal;

                return $v;
            });

            $fechaReferencia = Carbon::parse($fechaConsolidada)->startOfDay();
            $fechaLimite = $fechaReferencia->copy()->addDays(3)->endOfDay();

            $rangoDias = $viajesDelDia->map(fn($v) => Carbon::parse($v->fecha_salida)->format('Y-m-d'))
                ->filter(fn($f) => Carbon::parse($f)->between($fechaReferencia, $fechaLimite))
                ->unique()->sort()->values();

            $viajesPorUnidad = $viajesDelDia->groupBy('vehiculo_id');    

            $contarGranular = function($coleccion, $status, $productoNombre) {
                return $coleccion->where('status', $status)
                    ->filter(fn($v) => $v->producto && str_contains(strtoupper($v->producto->nombre), strtoupper($productoNombre)))
                    ->count();
            };

            $fletes = $viajesDelDia->filter(fn($v) => $v->es_flete);
            $operacionesBase = $viajesDelDia->reject(fn($v) => $v->es_flete);
            $cargas = $operacionesBase->where('es_carga', true);
            $despachos = $operacionesBase->where('es_despacho', true);

            $reporte = [
                'fecha'     => $fechaConsolidada,
                'despachos' => $this->generarEstructuraEstatus($despachos, $contarGranular),
                'cargas'    => $this->generarEstructuraEstatus($cargas, $contarGranular),
                'fletes'    => $this->generarEstructuraEstatus($fletes, $contarGranular),
            ];

            $totalDisponibles = Deposito::when($sedeId, fn($q) => $q->where('id_sede', $sedeId))->sum('nivel_actual_litros') ?? 0;
            $precargasDiesel  = DB::table('vehiculos_precargados')->where('id_tipo_combustible', 2)->where('estatus', 0)->when($sedeId, fn($q) => $q->where('id_sede', $sedeId))->sum('cantidad_litros') ?? 0;
            $precargasMgo     = DB::table('vehiculos_precargados')->where('id_tipo_combustible', 1)->where('estatus', 0)->when($sedeId, fn($q) => $q->where('id_sede', $sedeId))->sum('cantidad_litros') ?? 0;
            $tanque00         = Deposito::where('serial', '00')->first()?->nivel_actual_litros ?? 0;

            $totalDespachados  = $despachos->whereIn('status', ['EN RUTA', 'COMPLETADO'])->sum('litros_totales');
            $totalCarga        = $cargas->whereIn('status', ['EN RUTA', 'COMPLETADO'])->sum('litros_totales');
            $totalProgDespacho = $despachos->where('status', 'Programado')->sum('litros_totales');
            $totalProgCarga    = $cargas->where('status', 'Programado')->sum('litros_totales');

            $totalDisponibles += $precargasDiesel + $precargasMgo;

            // Retorna la data empaquetada lista para guardar en JSON o mostrar directamente
            return [
                'fecha'           => $fechaConsolidada,
                'viajesDelDia'    => $viajesDelDia,
                'reporte'         => $reporte,
                'viajesPorUnidad' => $viajesPorUnidad,
                'rangoDias'       => $rangoDias,
                'stats'           => [
                    'disponibles'   => $totalDisponibles,
                    'despachados'   => $totalDespachados,
                    'cargas'        => $totalCarga,
                    'prog_desp'     => $totalProgDespacho,
                    'prog_carg'     => $totalProgCarga,
                    'comprometidos' => $totalProgDespacho,
                    'tanque00'      => $tanque00
                ]
            ];
        },
        $fechasDisponibles
    );
}
    private function generarEstructuraEstatus($coleccion, $callback) {
        return [
            'programados' => ['ind' => $callback($coleccion, 'Programado', 'DIESEL'), 'mgo' => $callback($coleccion, 'Programado', 'M.G.O.')],
            'en_ruta'     => ['ind' => $callback($coleccion, 'EN RUTA', 'DIESEL'),     'mgo' => $callback($coleccion, 'EN RUTA', 'M.G.O.')],
            'completados' => ['ind' => $callback($coleccion, 'COMPLETADO', 'DIESEL'),  'mgo' => $callback($coleccion, 'COMPLETADO', 'M.G.O.')],
        ];
    }

    public function enviarWhatsappAjax($id)
    {
        try {
            $viaje = Viaje::findOrFail($id);
            $tokenInterno = config('services.reporte.internal_token');

            // 1. URL que ScreenshotOne visitará
            $urlInterna = route('viajes.imprimir', $id) . "?token=" . $tokenInterno;
            
            // 2. Construir URL de ScreenshotOne
            $accessKey = 'm7uxLbNHYl45Tg'; // O config('services.screenshotone.key')
            $apiUrl = "https://api.screenshotone.com/take?" . http_build_query([
                'access_key' => $accessKey,
                'url' => $urlInterna,
                'format' => 'png',
                'block_ads' => 'true',
                'block_cookie_banners' => 'true',
                'delay' => 2, 
                'timeout' => 60,
                'selector' => '#areaCapturaViaje', 
                'image_quality' => 80
            ]);

            // 3. OBTENER CAPTURA EN MEMORIA (Sin tocar el disco)
            // Hacemos una petición GET directa a ScreenshotOne esperando la imagen
            $screenshotResponse = Http::timeout(65)->get($apiUrl);

            if (!$screenshotResponse->successful()) {
                Log::error("Error de ScreenshotOne para viaje {$id}: " . $screenshotResponse->body());
                return response()->json([
                    'success' => false, 
                    'message' => 'La API de captura falló al generar la imagen.'
                ], 500);
            }

            // Convertimos el cuerpo binario de la respuesta directamente a Base64
            $base64 = base64_encode($screenshotResponse->body());
            $img_ready = "data:image/png;base64," . $base64;

            // 4. Preparar envío a WhatsApp
            $baseUrl = rtrim(config('services.whatsapp.url'), '/');
            $tokenWA = config('services.whatsapp.key');
            $endpoint = "{$baseUrl}/messages/image?token={$tokenWA}";
            
            $tituloCaption = "Planificación V-" . str_pad($viaje->id, 5, '0', STR_PAD_LEFT) . " - ".$viaje->destino_ciudad. " - " . date('d/m/Y');


            // Grupo 2: Operaciones
            $response = Http::asForm()->post($endpoint, [
                'token' => $tokenWA,
                'to' => config('services.whatsapp.group_operaciones'),
                'image' => $img_ready,
                'caption' => $tituloCaption,
            ]);

            if ($response->successful()) {
                return response()->json([
                    'success' => true, 
                    'message' => 'Captura enviada a ambos grupos exitosamente.'
                ]);
            }

            return response()->json([
                'success' => false, 
                'message' => 'Error en la API de WhatsApp al despachar los mensajes.'
            ], 500);

        } catch (\Exception $e) {
            Log::error("Error captura asíncrona en memoria viaje {$id}: " . $e->getMessage());
            return response()->json([
                'success' => false, 
                'message' => 'Error de proceso: ' . $e->getMessage()
            ], 500);
        }
    }

    public function imprimir($id, Request $request)
    {
        $tokenValido = config('services.reporte.internal_token');

        // Validación de seguridad para accesos anónimos/bots
        if (!auth()->check() && $request->get('token') !== $tokenValido) {
            abort(403, 'Acceso no autorizado');
        }

        // Carga optimizada de relaciones para evitar queries N+1 en el Blade
        $viaje = Viaje::with([
            'vehiculo', 
            'chofer.persona', 
            'ayudante.persona', 
            'sede', 
            'detalles.cliente',
            'detalles.buques',
            'chofer.persona',
            'ayudante.persona',
            'compraCombustible',
            'compraCombustible.planta'
            ])->findOrFail($id);

        return view('viajes.imprimir', compact('viaje'));
    }

  public function reporteEstrategico(Request $request)
{
    $fechaInicio       = $request->input('fecha_inicio', now()->startOfMonth()->toDateString());
    $fechaFin          = $request->input('fecha_fin', now()->endOfMonth()->toDateString());
    $choferId          = $request->input('chofer_id');
    $destino           = $request->input('destino_ciudad');
    $status            = $request->input('status');
    $tipoOperacion     = $request->input('tipo_operacion');
    $tipoCombustibleId = $request->input('tipo_combustible_id');
    $agruparPor = $request->input('agrupar_por', 'ninguno');

    // Predeterminar el año en curso cuando no se envían fechas
    $defaultInicio = now()->startOfYear()->toDateString();
    $defaultFin    = now()->endOfYear()->toDateString();

    $fechaInicio = $request->input('fecha_inicio', $defaultInicio);
    $fechaFin    = $request->input('fecha_fin', $defaultFin);

    // Soporte para selección múltiple (cliente_ids[]) y retrocompatibilidad con cliente_id
    $rawClienteIds = $request->input('cliente_ids', []);
    if (!is_array($rawClienteIds)) {
        $rawClienteIds = !empty($rawClienteIds) ? [$rawClienteIds] : [];
    }
    if (empty($rawClienteIds) && $request->filled('cliente_id')) {
        $rawClienteIds = [$request->input('cliente_id')];
    }
    $clienteIdsSeleccionados = array_values(array_unique(array_filter(array_map('intval', $rawClienteIds))));

    $mapaTipos = [
        1 => 'Venta MGO',
        2 => 'Venta Industrial',
        3 => 'Fletes',
        4 => 'Compras'
    ];

    // 1. RESOLVER JERARQUÍA DE MÚLTIPLES CLIENTES
    $clientesSeleccionados = collect();
    $clientIds = [];
    $esClientePrincipal = false;

    if (!empty($clienteIdsSeleccionados)) {
        $clientesSeleccionados = Cliente::with('sucursales')
            ->whereIn('id', $clienteIdsSeleccionados)
            ->get();

        foreach ($clientesSeleccionados as $cliSel) {
            $clientIds[] = $cliSel->id;
            if ($cliSel->parent == 0 || is_null($cliSel->parent)) {
                $esClientePrincipal = true;
                $sucursalIds = $cliSel->sucursales->pluck('id')->toArray();
                $clientIds = array_merge($clientIds, $sucursalIds);
            }
        }
        $clientIds = array_values(array_unique($clientIds));
    }

    // Mantener $clienteSeleccionado por compatibilidad si solo se eligió uno
    $clienteSeleccionado = $clientesSeleccionados->count() === 1 ? $clientesSeleccionados->first() : null;
    $clienteId = $clienteSeleccionado?->id;

    // 2. QUERY BASE CON EAGER LOADING DE COMPRA COMBUSTIBLE
    $query = Viaje::with([
        'chofer.persona',
        'ayudante_chofer.persona',
        'despachos.cliente.padre',
        'cliente.padre',
        'vehiculo',
        'tipoCombustible',
        'compraCombustible'
    ])->whereBetween('fecha_salida', [$fechaInicio . ' 00:00:00', $fechaFin . ' 23:59:59']);

    if ($choferId) $query->where('chofer_id', $choferId);
    if ($destino)  $query->where('destino_ciudad', $destino);
    if ($status)   $query->where('status', $status);

    if ($tipoCombustibleId) {
        $query->where(function ($q) use ($tipoCombustibleId) {
            $q->where('tipo', $tipoCombustibleId)
                ->orWhereHas('compraCombustible', function ($qCompra) use ($tipoCombustibleId) {
                    $qCompra->where('tipo', $tipoCombustibleId);
                });
        });
    }

    if (!empty($clientIds)) {
        $query->where(function ($q) use ($clientIds) {
            $q->whereIn('cliente_id', $clientIds)
                ->orWhereHas('despachos', function ($qd) use ($clientIds) {
                    $qd->whereIn('cliente_id', $clientIds);
                });
        });
    }

    if ($tipoOperacion) {
        if ($tipoOperacion === 'ventas') {
            $query->whereIn('tipo_planificacion', [1, 2]);
        } elseif (in_array((int)$tipoOperacion, [1, 2, 3, 4])) {
            $query->where('tipo_planificacion', (int)$tipoOperacion);
        }
    }

    $viajes = $query->get();

    // HELPER EN MEMORIA PARA RESOLVER EL NOMBRE DEL COMBUSTIBLE
    $resolverCombustible = function ($viaje) {
        if ($viaje->tipoCombustible) {
            return $viaje->tipoCombustible->nombre;
        }
        $compra = $viaje->compraCombustible->first();
        if ($compra && !empty($compra->tipo)) {
            return $compra->tipo == 1 ? 'M.G.O.' : ($compra->tipo == 2 ? 'DIESEL' : 'Sin Especificar');
        }
        return 'Sin Especificar';
    };

    // 3. TRANSFORMACIÓN DE VIAJES
    $viajes->transform(function ($v) use ($clientIds, $resolverCombustible) {
        $nombres = collect();
        $litrosFiltrados = 0;
        $tieneDespachos = $v->despachos->count() > 0;

        if ($tieneDespachos) {
            foreach ($v->despachos as $despacho) {
                $perteneceAlFiltro = empty($clientIds) || in_array($despacho->cliente_id, $clientIds);

                if ($perteneceAlFiltro) {
                    $litrosFiltrados += $despacho->litros;

                    if ($despacho->cliente) {
                        $nombres->push($despacho->cliente->nombre);
                    } elseif ($despacho->otro_cliente) {
                        $nombres->push($despacho->otro_cliente);
                    }
                }
            }
        } else {
            $perteneceAlFiltro = empty($clientIds) || in_array($v->cliente_id, $clientIds);

            if ($perteneceAlFiltro) {
                $litrosFiltrados = $v->litros ?? 0;

                if ($v->cliente) $nombres->push($v->cliente->nombre);
                if ($v->otro_cliente) $nombres->push($v->otro_cliente);
                if ($v->nombre_cliente_externo) $nombres->push($v->nombre_cliente_externo);
            }
        }

        $v->clientes_despachados = $nombres->unique()->filter()->implode(', ') ?: 'Sin Cliente';
        $v->litros_filtrados     = $litrosFiltrados;
        $v->nombre_combustible   = $resolverCombustible($v);
        $v->numero_factura       = $v->compraCombustible->pluck('numero_factura')->filter()->implode(', ') ?: 'N/A';

        return $v;
    });

    // 4. DESGLOSE INDIVIDUAL DE DESPACHOS
    $despachosDetalle = collect();
    foreach ($viajes as $viaje) {
        if ($viaje->despachos->count() > 0) {
            foreach ($viaje->despachos as $despacho) {
                if (!empty($clientIds) && !in_array($despacho->cliente_id, $clientIds)) {
                    continue;
                }
                $cliObj = $despacho->cliente;
                $despachosDetalle->push([
                    'viaje_id'              => $viaje->id,
                    'fecha'                 => $viaje->fecha_salida,
                    'destino'               => $viaje->destino_ciudad,
                    'chofer'                => $viaje->chofer ? ($viaje->chofer->persona->nombre . ' ' . $viaje->chofer->persona->apellido) : 'N/A',
                    'ayudante'              => $viaje->ayudante_chofer ? ($viaje->ayudante_chofer->persona->nombre . ' ' . $viaje->ayudante_chofer->persona->apellido) : 'N/A',
                    'cliente_nombre'        => $cliObj->nombre ?? ($despacho->otro_cliente ?? 'N/A'),
                    'cliente_id'            => $despacho->cliente_id,
                    'es_sucursal'           => $cliObj ? ($cliObj->parent > 0) : false,
                    'padre_nombre'          => $cliObj && $cliObj->padre ? $cliObj->padre->nombre : null,
                    'litros'                => $despacho->litros,
                    'tipo_planificacion_id' => $viaje->tipo_planificacion,
                    'tipo_operacion'        => $mapaTipos[$viaje->tipo_planificacion] ?? 'N/A',
                    'tipo_combustible'      => $viaje->nombre_combustible,
                ]);
            }
        } else {
            if (empty($clientIds) || in_array($viaje->cliente_id, $clientIds)) {
                $cliObj = $viaje->cliente;
                $despachosDetalle->push([
                    'viaje_id'              => $viaje->id,
                    'fecha'                 => $viaje->fecha_salida,
                    'destino'               => $viaje->destino_ciudad,
                    'chofer'                => $viaje->chofer ? ($viaje->chofer->persona->nombre . ' ' . $viaje->chofer->persona->apellido) : 'N/A',
                    'ayudante'              => $viaje->ayudante_chofer ? ($viaje->ayudante_chofer->persona->nombre . ' ' . $viaje->ayudante_chofer->persona->apellido) : 'N/A',
                    'cliente_nombre'        => $cliObj->nombre ?? ($viaje->otro_cliente ?? 'N/A'),
                    'cliente_id'            => $viaje->cliente_id,
                    'es_sucursal'           => $cliObj ? ($cliObj->parent > 0) : false,
                    'padre_nombre'          => $cliObj && $cliObj->padre ? $cliObj->padre->nombre : null,
                    'litros'                => $viaje->litros ?? 0,
                    'tipo_planificacion_id' => $viaje->tipo_planificacion,
                    'tipo_operacion'        => $mapaTipos[$viaje->tipo_planificacion] ?? 'N/A',
                    'tipo_combustible'      => $viaje->nombre_combustible,
                ]);
            }
        }
    }

    // 5. KPIs GENERALES
    $totalViajes = $viajes->count();

    $despachosVentas = $despachosDetalle->whereIn('tipo_planificacion_id', [1, 2]);
    $totalDespachos  = $despachosVentas->count();
    $totalLitros     = $despachosVentas->sum('litros');

    $viajesCompras      = $viajes->where('tipo_planificacion', 4);
    $totalCompras       = $viajesCompras->count();
    $totalLitrosCompras = $viajesCompras->sum('litros_filtrados');

    // Agrupaciones de gráficos
    $viajesPorDestino  = $viajes->groupBy(fn($v) => $v->destino_ciudad ?: 'Sin Destino')->map->count()->sortDesc()->take(5);
    $viajesPorStatus   = $viajes->groupBy(fn($v) => $v->status ?: 'Sin Estatus')->map->count();
    $viajesPorChofer   = $viajes->groupBy(fn($v) => $v->chofer ? ($v->chofer->persona->nombre . ' ' . $v->chofer->persona->apellido) : 'Sin Chofer')->map->count()->sortDesc();
    $viajesPorAyudante = $viajes->filter(fn($v) => $v->ayudante_chofer != null)
        ->groupBy(fn($v) => $v->ayudante_chofer->persona->nombre . ' ' . $v->ayudante_chofer->persona->apellido)
        ->map->count()->sortDesc();

    // Gráficas específicas para clientes seleccionados (volumen en litros y cantidad de despachos)
    $volumenPorCliente = $despachosDetalle
        ->groupBy('cliente_nombre')
        ->map(fn($items) => round($items->sum('litros'), 2))
        ->sortDesc();

    $despachosPorCliente = $despachosDetalle
        ->groupBy('cliente_nombre')
        ->map->count()
        ->sortDesc();

    // 6. LÓGICA DE AGRUPACIÓN Y TABLAS DE CLIENTES
    $tablaAgrupada = null;
    $tablaAgrupadaAyudantes = null;
    $tablasPorTipo = null;
    $tablaAgrupadaSucursales = null;
    $tablaClientesFiltrados = null;

    $todosClientes = Cliente::all()->keyBy('id');

    $construirTablaClientes = function () use ($despachosDetalle, $todosClientes) {
        return $despachosDetalle->groupBy(function ($item) use ($todosClientes) {
            $cli = $todosClientes->get($item['cliente_id']);
            if ($cli) {
                if ($cli->parent > 0 && $parentCli = $todosClientes->get($cli->parent)) {
                    return $parentCli->nombre . ' (Principal)';
                }
                return $cli->nombre;
            }
            return $item['cliente_nombre'] ?: 'Sin Cliente';
        })->map(function ($items, $key) {
            return [
                'criterio'        => $key,
                'total_viajes'    => $items->pluck('viaje_id')->unique()->count(),
                'total_despachos' => $items->count(),
                'total_litros'    => $items->sum('litros')
            ];
        })->sortByDesc('total_litros');
    };

    $construirTablaSucursales = function () use ($despachosDetalle, $todosClientes) {
        return $despachosDetalle->groupBy(function ($item) use ($todosClientes) {
            $cli = $todosClientes->get($item['cliente_id']);
            return $cli ? $cli->nombre : ($item['cliente_nombre'] ?: 'Sin Cliente');
        })->map(function ($items, $key) {
            return [
                'sucursal'        => $key,
                'total_viajes'    => $items->pluck('viaje_id')->unique()->count(),
                'total_despachos' => $items->count(),
                'total_litros'    => $items->sum('litros')
            ];
        })->sortByDesc('total_litros');
    };

    if (!empty($clienteIdsSeleccionados)) {
        $tablaClientesFiltrados = $construirTablaClientes();
        if ($esClientePrincipal) {
            $tablaAgrupadaSucursales = $construirTablaSucursales();
        }
    }

    if ($agruparPor === 'chofer') {
        $tablaAgrupada = $viajes->groupBy(function ($v) {
            return $v->chofer ? ($v->chofer->persona->nombre . ' ' . $v->chofer->persona->apellido) : 'Sin Chofer';
        })->map(function ($items, $key) {
            return [
                'criterio'     => $key,
                'total_viajes' => $items->count(),
                'total_litros' => $items->sum('litros_filtrados')
            ];
        })->sortByDesc('total_viajes');

        $tablaAgrupadaAyudantes = $viajes->filter(fn($v) => $v->ayudante_chofer != null)
            ->groupBy(function ($v) {
                return $v->ayudante_chofer->persona->nombre . ' ' . $v->ayudante_chofer->persona->apellido;
            })->map(function ($items, $key) {
                return [
                    'criterio'     => $key,
                    'total_viajes' => $items->count(),
                    'total_litros' => $items->sum('litros_filtrados')
                ];
            })->sortByDesc('total_viajes');
    } elseif ($agruparPor === 'destino') {
        $tablaAgrupada = $viajes->groupBy('destino_ciudad')->map(function ($items, $key) {
            return [
                'criterio'     => $key ?: 'Sin Destino',
                'total_viajes' => $items->count(),
                'total_litros' => $items->sum('litros_filtrados')
            ];
        })->sortByDesc('total_viajes');
    } elseif ($agruparPor === 'cliente') {
        $tablaAgrupada = $construirTablaClientes();
        if ($esClientePrincipal) {
            $tablaAgrupadaSucursales = $construirTablaSucursales();
        }
    } elseif ($agruparPor === 'tipo_operacion') {
        $tablaAgrupada = $viajes->groupBy(function ($v) use ($mapaTipos) {
            return $mapaTipos[$v->tipo_planificacion] ?? 'Otros / No Definido';
        })->map(function ($items, $key) {
            return [
                'criterio'     => $key,
                'total_viajes' => $items->count(),
                'total_litros' => $items->sum('litros_filtrados')
            ];
        })->sortByDesc('total_viajes');

        $tablasPorTipo = $viajes->groupBy(function ($v) use ($mapaTipos) {
            return $mapaTipos[$v->tipo_planificacion] ?? 'Otros / No Definido';
        });
    } elseif ($agruparPor === 'tipo_combustible') {
        $tablaAgrupada = $viajes->groupBy('nombre_combustible')->map(function ($items, $key) {
            return [
                'criterio'     => $key,
                'total_viajes' => $items->count(),
                'total_litros' => $items->sum('litros_filtrados')
            ];
        })->sortByDesc('total_litros');

        $tablasPorTipo = $viajes->groupBy('nombre_combustible');
    } elseif ($agruparPor === 'operacion_combustible') {
        $tablaAgrupada = $viajes->groupBy(function ($v) use ($mapaTipos) {
            $operacion = $mapaTipos[$v->tipo_planificacion] ?? 'Otros';
            return $operacion . ' (' . $v->nombre_combustible . ')';
        })->map(function ($items, $key) {
            return [
                'criterio'     => $key,
                'total_viajes' => $items->count(),
                'total_litros' => $items->sum('litros_filtrados')
            ];
        })->sortByDesc('total_litros');

        $tablasPorTipo = $viajes->groupBy(function ($v) use ($mapaTipos) {
            $operacion = $mapaTipos[$v->tipo_planificacion] ?? 'Otros';
            return $operacion . ' (' . $v->nombre_combustible . ')';
        });
    } elseif ($agruparPor === 'mes_anio') {
        $gruposMes = $viajes->groupBy(function ($v) {
            return \Carbon\Carbon::parse($v->fecha_salida)->format('Y-m');
        })->sortKeys();

        $tablaAgrupada = $gruposMes->map(function ($items, $ym) {
            $fecha = \Carbon\Carbon::createFromFormat('Y-m', $ym)->locale('es');

            $viajesVentas = $items->whereIn('tipo_planificacion', [1, 2]);
            $viajesCompras = $items->where('tipo_planificacion', 4);

            $litrosVentas = $viajesVentas->sum(function ($v) {
                return $v->despachos->count() > 0
                    ? $v->despachos->whereIn('cliente_id', $v->despachos->pluck('cliente_id'))->sum('litros')
                    : $v->litros_filtrados;
            });

            // Si ya transformaste $v->litros_filtrados, puedes usar directamente:
            $litrosVentas = $viajesVentas->sum('litros_filtrados');
            $litrosCompras = $viajesCompras->sum('litros_filtrados');

            $despachosVentas = $viajesVentas->sum(fn($v) => $v->despachos->count() > 0 ? $v->despachos->count() : 1);
            $despachosCompras = $viajesCompras->sum(fn($v) => $v->despachos->count() > 0 ? $v->despachos->count() : 1);

            return [
                'criterio'          => ucfirst($fecha->translatedFormat('M Y')),
                'clave_orden'       => $ym,
                'viajes_ventas'     => $viajesVentas->count(),
                'despachos_ventas'  => $despachosVentas,
                'litros_ventas'     => $litrosVentas,
                'viajes_compras'    => $viajesCompras->count(),
                'despachos_compras' => $despachosCompras,
                'litros_compras'    => $litrosCompras,
                'total_viajes'      => $items->count(),
               // 'total_litros'      => $litrosVentas + $litrosCompras,
                'balance_litros'    => $litrosCompras - $litrosVentas,
            ];
        })->values();

        $tablasPorTipo = $gruposMes->mapWithKeys(function ($items, $ym) {
            $etiqueta = ucfirst(\Carbon\Carbon::createFromFormat('Y-m', $ym)->locale('es')->translatedFormat('F Y'));
            return [$etiqueta => $items];
        });
    }

    $clientes           = Cliente::with('padre')->orderBy('parent')->orderBy('nombre')->get();
    $choferes           = Chofer::with('persona')->get();
    $tiposCombustible   = TipoCombustible::orderBy('nombre')->get();
    $destinos           = Viaje::distinct()->pluck('destino_ciudad')->filter();
    $estadosDisponibles = Viaje::distinct()->pluck('status')->filter();
    $viajesPorMes = $viajes->groupBy(fn($v) => \Carbon\Carbon::parse($v->fecha_salida)->format('Y-m'))
        ->sortKeys()
        ->mapWithKeys(function ($items, $ym) {
            $label = ucfirst(\Carbon\Carbon::createFromFormat('Y-m', $ym)->locale('es')->translatedFormat('M Y'));
            return [$label => $items->count()];
        });

    $volumenPorMes = $viajes->groupBy(fn($v) => \Carbon\Carbon::parse($v->fecha_salida)->format('Y-m'))
        ->sortKeys()
        ->mapWithKeys(function ($items, $ym) {
            $label = ucfirst(\Carbon\Carbon::createFromFormat('Y-m', $ym)->locale('es')->translatedFormat('M Y'));
            return [$label => round($items->sum('litros_filtrados'), 2)];
        });

       $seriesMesComparativa = $viajes->groupBy(fn($v) => \Carbon\Carbon::parse($v->fecha_salida)->format('Y-m'))
        ->sortKeys()
        ->map(function ($items, $ym) {
            $label = ucfirst(\Carbon\Carbon::createFromFormat('Y-m', $ym)->locale('es')->translatedFormat('M Y'));
            return [
                'label'          => $label,
                'litros_ventas'  => round($items->whereIn('tipo_planificacion', [1, 2])->sum('litros_filtrados'), 2),
                'litros_compras' => round($items->where('tipo_planificacion', 4)->sum('litros_filtrados'), 2),
            ];
        })->values();

    return view('viajes.reporte_estrategico', compact(
        'viajes', 'tablaAgrupada', 'tablaAgrupadaAyudantes', 'tablasPorTipo', 'despachosDetalle',
        'tablaAgrupadaSucursales', 'tablaClientesFiltrados', 'agruparPor', 'totalViajes',
        'totalDespachos', 'totalLitros', 'totalCompras', 'totalLitrosCompras',
        'clienteSeleccionado', 'clientesSeleccionados', 'clienteIdsSeleccionados',
        'esClientePrincipal', 'viajesPorDestino', 'viajesPorChofer', 'viajesPorAyudante',
        'viajesPorStatus', 'volumenPorCliente', 'despachosPorCliente', 'choferes', 'clientes',
        'tiposCombustible', 'destinos', 'estadosDisponibles', 'mapaTipos', 'fechaInicio',
        'fechaFin', 'choferId', 'clienteId', 'tipoCombustibleId', 'destino', 'status',
        'tipoOperacion', 'viajesPorMes', 'volumenPorMes', 'seriesMesComparativa'
    ));
}
}