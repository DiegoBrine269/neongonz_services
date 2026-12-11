<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>Cotización</title>

    <style> 

        body {
            font-family: Arial, Helvetica, sans-serif;
        }

        html {
            width:100%;
            margin: 40px 60px;
            font-size: 12px;
        }

        img{
            max-width: 100%;
        }

        .d-inline-block {
            display: inline-block;
        }
        
        
        .bold {
            font-weight: bold;
        }
    
        .text-right {
            text-align: right;
        }

        .text-center {
            text-align: center;
        }

        .text-left {
            text-align: left;
        }

        table {
            width: 100%;
        } 

        table, tr, td {
            padding-left: 0;
        }

        .header-text {
            text-align: center;
            font-size: 15px;
            padding-top: 0; 
        }

        .nombre {
            font-size: 15px;
        }

        .titulo {
            width: 25%;
            color: rgb(126, 126, 126) ;
            font-size: 30px;
            text-align: right
        }

        .datos {
            width: 100%;
        }

        .fecha {
            width: 100%;
        }

        .fiscales, p {
            margin-top: 0px;
            margin-bottom: 2px;
        }

        .cotizacion {
            padding: 0;
            vertical-align:top;
        }

        .lista td, .lista th {
            border: 1px solid rgb(104, 103, 103);
            border-collapse: collapse;
            padding: 2px 4px;
            height: 15px;
        }

        .encabezado-rojo {
            background-color: #a30000;
            color: white;
            font-weight: bold;
        }

        .border {
            border: 1px solid black;
        }

        .no-border {
            border: none!important;
        }

        .no-bg {
            background-color: transparent;
        }


    </style>
</head>
<body>
    <header>
        <table>
            <tr>
                <td style="width: 32%; padding:20px">
                    <div style="width:50%; text-align: center">
                        <img class="logo" src="{{ public_path('images/Logo-rojo.png') }}" alt="Logotipo de neongonz">
                    </div>
                </td>
                
                <td>
                    <div class="header-text">
                        <p class="nombre bold">{{ $businessProfile->business_name }}</p>
                    </div>
                    
                    <div style="text-align: center; font-size: 11px">
                        <p>{{ $businessProfile->legal_name }} {{ $businessProfile->rfc }}</p>
                        <p>{{ $businessProfile->address }}</p>
                        <p>Correo: {{ $businessProfile->email }}</p>
                        <p>Teléfono: {{ $businessProfile->phone }}</p>
                    </div>

                </td>
        
                <td style="width: 32%; padding-left:5px;">
                    <div style="width:100%; border: 1px solid black; padding: 8px; font-size: 10px;">
                        <p class="bold" style=" text-align: center; text-transform: uppercase">Cotización</p>
                        <p><span class="bold" >Número:</span> {{$invoice->invoice_number}}</p>
                        <p><span class="bold" >Lugar de expedición</span>: Ciudad de México</p>
                        <p><span class="bold" >Fecha de expedición</span>: {{$date}}</p>
                    </div>
                </td>
            </tr>
        </table>
    </header>



            

    <main>

        <br>
        <p class="bold">Cotización para:</p>
        <table class="destinatario">
            <tr>
                <td style="width: 75%; padding:0">
                    <p> BIMBO, S.A DE C.V</p>
                    <p> {{ $invoice->centre->name }}</p>
                </td>
                <td>
                    <p style="line-height:80% margin:0; text-align: right"><span class="bold">At'n:</span> {{ $responsible->name }}</p> 
                </td>
            </tr>
            {{-- <tr>
                <td>
                </td>
            </tr> --}}
        </table>
    
        <br>
    
        @if (isset($created_at_dates) && count($created_at_dates) > 0)
            @php
                $formatted_dates = '';
                if(count($created_at_dates) === 1){
                    $formatted_dates = Carbon\Carbon::parse($created_at_dates[0])->locale('es')->translatedFormat('j \\d\\e F \\d\\e Y');
                } else {
                    $minDate = Carbon\Carbon::parse(min($created_at_dates))->locale('es')->translatedFormat('j \\d\\e F \\d\\e Y');
                    $maxDate = Carbon\Carbon::parse(max($created_at_dates))->locale('es')->translatedFormat('j \\d\\e F \\d\\e Y');
                    $formatted_dates = 'del ' . $minDate . ' al ' . $maxDate;
                }
            @endphp
            <p>Fecha(s) en que se realizaron los servicios: {{ $formatted_dates }}</p>
        @endif
        @if ($invoice->comments)
            <p><span class="bold">Comentarios o instrucciones especiales:</span> {{$invoice->comments}} </p>
        @endif
        <table class="lista" cellspacing="0" cellpadding="0">
            <tr>
                <th class="bold encabezado-rojo">Cantidad</th>
                <th class="bold encabezado-rojo">Descripción</th>
                <th class="bold encabezado-rojo">Precio</th>
                <th class="bold encabezado-rojo">Total</th>
            </tr>

            @php
                $grandTotal = 0; // Variable para acumular el total
                $totalRows = 0;
            @endphp


            @if($invoice->rows->count() > 0)
                @foreach ($invoice->rows as $row)
                    <tr>
                        <td class="text-center" style="min-width: 70px">{{ $row->quantity }}</td>
                        <td >
                            {{ $row->concept }} 
                        </td>
                        <td class="text-right" style="min-width: 70px"><span class="text-left">$</span> {{ number_format($row->price, 2) }}</td>
                        <td class="text-right" style="min-width: 70px"><span class="text-left">$</span> {{ number_format($row->total, 2) }}</td>
                    </tr>

                    @php
                        $grandTotal += $row->total; 
                    @endphp
                @endforeach
        
            {{-- Si no es custom, muestra los vehículos agrupados por proyecto y tipo --}}
            @else
                @foreach ($projects as $project)                
                    @foreach ($project->vehicles_grouped_by_price as $price => $grouped_by_price)

                        @foreach ($grouped_by_price as $data)
                            @php
                                $grouped_vehicles_by_type = $data['group'];
                                $type = $data['type'];
                                // $grouped_vehicles = $data['group']; // Obtén el grupo de vehículos
                                $totalForGroup = $grouped_vehicles_by_type->sum('price'); // Calcula el total del grupo
                                $grandTotal += $totalForGroup; 

                                $totalRows++;
                            @endphp
                            <tr>
                                <td class="text-center" style="min-width: 70px">{{ count( $grouped_vehicles_by_type) }}</td>
                                <td >
                                    {{ $project->service . " (" . $type ."):" }} 
                                    {{ implode(', ', $grouped_vehicles_by_type->pluck('eco')->toArray()) }}
                                </td>
                                <td class="text-right" style="min-width: 70px"><span class="text-left">$</span> {{ number_format($price,2) }}</td>
                                <td class="text-right" style="white-space: nowrap;">
                                    $ {{ number_format($totalForGroup, 2) }}
                                </td>
                            </tr>
                        @endforeach
                    @endforeach
                @endforeach
            @endif


                
                {{-- Acompletar para que sean mínimo 10 filas --}}
                @for($i = $totalRows; $i < 10; $i++)
                    <tr>
                        <td></td>
                        <td></td>
                        <td></td>
                        <td></td>
                    </tr>
                @endfor

                <tr>
                    <td class="no-border no-bg"></td>
                    <td class="no-border no-bg"></td>
                    <td class="encabezado-azul">SUBTOTAL</td>                    
                    <td class="text-right" style="white-space: nowrap;">
                        $ {{ number_format($grandTotal, 2) }}
                    </td>
                </tr>
        </table>
    </main>

    <br>

    <footer>
        <p class="bold">NOTA: Los precios antes mencionados no incluyen IVA.</p>
        <p>Si tiene alguna duda con respecto a esta cotización, favor de comunicarse al {{ $businessProfile->phone }} con atención a {{ $businessProfile->contact_name }}.</p>
    </footer>

</body>
</html>