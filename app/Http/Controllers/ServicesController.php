<?php

namespace App\Http\Controllers;

use App\Models\Service;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;

class ServicesController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $query = Service::with(['prices.vehicleType', 'prices.centre'])->orderBy('name', 'asc')->where('is_visible', true);
        $services = $query->get();


        return $services;
    }


    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {

        $fields = $request->validate([
            'name' => 'required|unique:services,name',
            'multiple_quantity' => 'boolean',
            // 'is_public' => 'boolean|required',
        ],[
            'name.required' => 'El nombre del servicio es obligatorio',
            'name.unique' => 'El nombre del servicio ya existe',
            'multiple.boolean' => "El campo debe ser verdadero o falso",
            // 'is_public.boolean' => 'El campo is_public debe ser verdadero o falso',
            // 'is_public.required' => 'El campo is_public es obligatorio',
        ]);

        // dump($fields);

        $service = Service::create([
            'name' => $fields['name'],
            'multiple_quantity' => $fields['multiple_quantity'] ?? false,
            // 'is_public' => $fields['is_public'],
        ]);

        return response()->json([
            'message' => 'Servicio creado correctamente',
            'service' => $service,
        ], 201);

    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $service = Service::with('vehicleTypes')->find($id);


        if (!$service) {
            return response()->json([
                'message' => 'Servicio no encontrado',
            ], 404);
        }

        return response()->json($service);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {


        $service = Service::find($id);

        if (!$service) {
            return response()->json([
                'message' => 'Servicio no encontrado',
            ], 404);
        }

        $fields = $request->validate([
            'name' => 'required|unique:services,name,' . $service->id,
            'vehicles_types_prices' => 'array',
            'vehicles_types_prices.*.price' => 'nullable|numeric|min:1',
            'vehicles_types_prices.*.vehicle_type_id' => 'exists:vehicles_types,id',
            'centre_id' => 'nullable|exists:centres,id',
            'sat_unit_key' => 'required|string',
            'sat_key_prod_serv' => 'required|string|digits:8',
            'multiple_quantity' => 'boolean',
        ],[
            'name.required' => 'El nombre del servicio es obligatorio',
            'name.unique' => 'El nombre del servicio ya existe',
            'vehicles_types_prices.array' => 'El precio de los tipos de vehículos debe ser un array',
            'vehicles_types_prices.*.vehicle_type_id.exists' => 'El id del tipo de vehículo no existe',
            'centre_id.exists' => 'El id del centro no existe',
            'sat_unit_key.required' => 'La clave de unidad SAT es obligatoria',
            'sat_unit_key.string' => 'La clave de unidad SAT debe ser una cadena de texto',
            'sat_key_prod_serv.required' => 'La clave de producto o servicio SAT es obligatoria',
            'sat_key_prod_serv.string' => 'La clave de producto o servicio SAT debe ser una cadena de texto',
            'sat_key_prod_serv.digits' => 'La clave de producto o servicio SAT debe tener 8 dígitos',
            'multiple_quantity.boolean' => 'El campo multiple_quantity debe ser verdadero o falso',
        ]);

        $centre_id = $fields['centre_id'] ?? null;

        // Actualizar los precios de los tipos de vehículos
        if ($request->vehicles_types_prices) {
            foreach ($request->vehicles_types_prices as $item) {

            if (is_null($item['price']) || $item['price'] === '') {
                // Si el precio es null, borrar el registro si existe
                DB::table('service_vehicle_type')
                    ->where('service_id', $service->id)
                    ->where('vehicle_type_id', $item['vehicle_type_id'])
                    ->where('centre_id', $centre_id)
                    ->delete();
                continue;
            }

            // Insertando o actualizando en la tabla pivote
            DB::table('service_vehicle_type')
                ->updateOrInsert(
                    [
                        'service_id' => $service->id,
                        'vehicle_type_id' => $item['vehicle_type_id'],
                        'centre_id' => $centre_id,
                    ],
                    [
                        'price' => $item['price'],
                    ]
                );
            }
        }
        $service->update($fields);

        return response()->json([
            'message' => 'Servicio actualizado correctamente',
            'service' => $service,
        ]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        //
    }
}
