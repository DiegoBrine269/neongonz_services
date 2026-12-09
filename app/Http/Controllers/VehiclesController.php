<?php

namespace App\Http\Controllers;

use App\Models\ProjectVehicle;
use App\Models\Vehicle;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;

class VehiclesController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $vehicles = [];

        // dump($request->editing_invoice);

        if ($request->invoice == 'pending') {
            $vehicles = ProjectVehicle::with([
                'vehicle:id,eco,vehicle_type_id', 
                'vehicle.type:id,type',
                'project.centre:id,name',
                'project.service:id,name',
                'project.service.vehicleTypes:id',

            ])
            ->select('id', 'vehicle_id', 'project_id', 'quantity', 'created_at')
            ->when(
                $request->editing_invoice,
                fn($q) => $q->where(function ($sub) use ($request) {
                    $sub->whereNull('invoice_id')
                        ->orWhere('invoice_id', $request->editing_invoice);
                }),
                fn($q) => $q->whereNull('invoice_id')
            )
            ->when($request->has('centre_id'), function ($query) use ($request) {
                $query->whereHas('project', function ($q) use ($request) {
                    $q->where('centre_id', $request->centre_id);
                });
            })
            // Filtro para evitar aquellas que ya se facturaron fuera del sistema
            ->where('created_at', '>=', '2025-09-01') 
            ->get()
            ->map(function ($projectVehicle) {
                $vehicleTypeId = $projectVehicle->vehicle->vehicle_type_id;

                return [
                    'id' => $projectVehicle->id,
                    'vehicle_id' => $projectVehicle->vehicle->id,
                    'eco' => $projectVehicle->vehicle->eco ?? null,
                    'centre_id' => $projectVehicle->project->centre->id ?? null,
                    'vehicle_type_id' => $vehicleTypeId,
                    'type' => $projectVehicle->vehicle->type->type,
                    'quantity' => $projectVehicle->quantity,
                    'project_id' => $projectVehicle->project->id,
                    'created_at' => $projectVehicle->created_at,
                    'project' => [
                        'id' => $projectVehicle->project->id,
                        'service' => $projectVehicle->project->service->name,
                        'service_id' => $projectVehicle->project->service->id,
                        'centre_id' => $projectVehicle->project->centre_id,
                        'date' => $projectVehicle->project->date,
                    ],

                    // ✅ ya resuelto con centre_id + fallback a null
                    'price' => $projectVehicle->price,
                ];
            });
        }
        else{
            $query = Vehicle::with([
                'centre:id,name',
                'type',
               'projects' => function ($query) {
                    $query->orderBy('project_vehicles.created_at', 'desc')
                        ->limit(5)
                        ->with(['centre:id,name', 'service:id,name'])
                        ->select('projects.id', 'centre_id', 'service_id', 'date')
                        ->withPivot('created_at'); // necesario para que el orderBy funcione
                }
            ])->select('id', 'eco', 'centre_id', 'vehicle_type_id');

            
            // Apply filters from the request
            if ($request->has('filter')) {
                foreach ($request->filter as $filter) {
                    if (isset($filter['field'], $filter['type'], $filter['value'])) {
            
                        $field = $filter['field'];
                        $type = $filter['type'];
                        $value = $filter['value'];
            
                        // Si el filtro es para un campo relacionado
                        if ($field === 'centre.name') {
                            $query->whereHas('centre', function ($q) use ($type, $value) {
                                if ($type === 'like') {
                                    $q->where('name', 'ilike', '%' . $value . '%');
                                } elseif ($type === '=') {
                                    $q->where('name', '=', $value);
                                }
                            });
                        } elseif ($field === 'type') {
                            $query->whereHas('type', function ($q) use ($type, $value) {
                                if ($type === 'like') {
                                    $q->where('type', 'ilike', '%' . $value . '%');
                                } elseif ($type === '=') {
                                    $q->where('type', '=', $value);
                                }
                            });
                        } else {
                            // Campo directo del modelo Vehicle
                            if ($type === 'like') {
                                $query->where($field, 'ilike', '%' . $value . '%');
                            } elseif ($type === '=') {
                                $query->where($field, '=', $value);
                            }
                        }
                    }
                }
            }
        

            $vehicles = $query->orderBy('eco', 'asc')->paginate($request->get('size', 20));

            $vehicles->getCollection()->transform(function ($vehicle) {
                // $vehicle->type = $vehicle->type->type;
                // dump($vehicle->type);
                $vehicle->projects = $vehicle->projects->map(function ($project) {
                    $project->service = $project->service->name;
                    $project->centre  = $project->centre->name;
                    unset($project->service_id, $project->centre_id, $project->pivot);
                    return $project;
                });

                return $vehicle; // ← esto faltaba
            });
        }



        return $vehicles;
    }
    
    public function show(string $eco)
    {
        $vehicle = Vehicle::with([
            'centre',
            'type',
            'projects' => function ($query) {
                $query->orderBy('date', 'desc');
            },
            'projects.centre',
            'projects.service',
        ])->where('eco', $eco)->first();

        return $vehicle;
    }



    public function store(Request $request)
    {
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $fields = $request->validate([
            'centre_id' => 'nullable|exists:centres,id' 
        ],[
            'centre_id.exists' => 'El centro seleccionado no es válido'
        ]);

        $vehicle = Vehicle::find($id);

        $vehicle->update($fields);

        return $vehicle;
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {

    }

    public function getTypes()
    {
        $types = DB::table('vehicles_types')->select(['id', 'type', 'order'])->orderBy('order')->get();
        return response()->json($types);
    }

    public function storeType(Request $request)
    {
        $fields = $request->validate([
            'type' => 'required|string|unique:vehicles_types,type',
        ], [
            'type.required' => 'El campo tipo es obligatorio',
            'type.string' => 'El campo tipo debe ser una cadena de texto',
            'type.unique' => 'Ya existe un tipo de vehículo con ese nombre',
        ]);

        $maxOrder = DB::table('vehicles_types')->max('order');
        $newType = DB::table('vehicles_types')->insertGetId([
            'type' => $fields['type'],
            'order' => $maxOrder + 1,
        ]);

        return response()->json(['id' => $newType, 'type' => $fields['type']], 201);        
    }

    public function updateType(Request $request, $id)
    {
        $fields = $request->validate([
            'type' => 'required|string|unique:vehicles_types,type,' . $id,
            'order' => 'nullable|integer'
        ], [
            'type.required' => 'El campo tipo es obligatorio',
            'type.string' => 'El campo tipo debe ser una cadena de texto',
            'type.unique' => 'Ya existe un tipo de vehículo con ese nombre',
            'order.integer' => 'El campo orden debe ser un número entero',
        ]);

        DB::table('vehicles_types')->where('id', $id)->update($fields);

        return response()->json(['id' => $id, 'type' => $fields['type']], 200);
    }
}
