<div class="">
    @livewire('menu',['entidad'=>$entidadModel,'ruta'=>$ruta,'iconos'=>false],key($entidadModel->id))

    <div class="p-1 mx-2">
        @if($contactoId)
        <h1 class="text-2xl font-semibold text-gray-900"> Nueva contacto para Entidad {{ $contacto->entidad }}</h1>
        <input type="hidden" wire:model="contactoId"/>
        @else
            @if($entidad)
                <div class="flex flex-wrap items-center" style="column-gap:1.5rem; row-gap:.25rem">
                    <h1 class="text-2xl font-semibold text-gray-900">Entidad: {{ $entidad['entidad'] }}
                        @if($entidad['nif']) <span class="text-lg text-gray-500 "> ({{  $entidad['nif'] }})</span> @endif
                    </h1>
                    @if($entidadModel->id)
                        <x-buscador-entidad :entidad="$entidadModel" :ruta="$ruta"/>
                    @endif
                </div>
            @else
            <h1 class="text-2xl font-semibold text-gray-900">Nueva Entidad</h1>
            @endif
        @endif
    </div>
    <div class="py-1 space-y-4">
        @include('errores')
    </div>
    <x-jet-validation-errors/>

    <div class="flex-col space-y-4 text-gray-500">
        <form wire:submit.prevent="save" class="">
        {{-- Sin permiso de escritura: todo el formulario en solo lectura --}}
        <fieldset class="contents" @cannot('entidades.editar') disabled @endcannot>
            <div class="px-2 mx-2 my-1 rounded-md bg-blue-50">
                <h3 class="font-semibold ">Datos generales</h3>
                <x-jet-input  wire:model.defer="entidad.id" type="hidden"/>
                <x-jet-input  wire:model.defer="contacto" type="hidden"/>
                <hr>
            </div>
            <div class="flex flex-col mx-2 space-y-4 md:space-y-0 md:flex-row md:space-x-4">
                <div class="w-full form-item">
                    <x-jet-label for="entidad">{{ __('Entidad') }}</x-jet-label>
                    <x-jet-input  wire:model.defer="entidad.entidad" type="text" class="w-full " id="entidad" name="entidad" :value="old('entidad') "/>
                    <x-jet-input-error for="entidad" class="mt-2" />
                </div>
                <div class="w-full form-item">
                    <x-jet-label for="alias" >{{ __('Alias') }}</x-jet-label>
                    <x-jet-input  wire:model.defer="entidad.alias" type="text" id="alias" maxlength="255" class="w-full" title="Nombre corto: si lo tiene, sustituye al nombre en listas como Libros IVA e Impuestos"/>
                    <x-jet-input-error for="alias" class="mt-2" />
                </div>
                <div class="w-full form-item">
                    <x-jet-label for="nif">{{ __('Nif') }}</x-jet-label>
                    <x-jet-input  wire:model.defer="entidad.nif" type="text" id="nif" name="nif" :value="old('nif')" class="w-full"/>
                    <x-jet-input-error for="nif" class="mt-2" />
                </div>
                <div class="w-full form-item">
                    <x-jet-label for="emailgral">{{ __('Email Gral') }}</x-jet-label>
                    <x-jet-input  wire:model.defer="entidad.emailgral" type="text" id="emailgral" name="emailgral" :value="old('emailgral')" class="w-full"/>
                </div>
                <div class="w-full form-item">
                    <x-jet-label for="emailadm">{{ __('Email Adm') }}</x-jet-label>
                    <x-jet-input  wire:model.defer="entidad.emailadm" type="text" id="emailadm" name="emailadm" :value="old('emailadm')" class="w-full" maxlength="500" placeholder="uno@x.com; otro@x.com" title="Varios separados por ; (a ellos va la petición de documentación)"/>
                </div>
                <div class="w-full form-item">
                    <x-jet-label for="web">{{ __('Web') }}</x-jet-label>
                    <x-jet-input  wire:model.defer="entidad.web" type="text" id="web" name="web" :value="old('web')" class="w-full"/>
                </div>
                <div class="w-full form-item">
                    <x-jet-label for="tfno">{{ __('Tfno.') }}</x-jet-label>
                    <x-jet-input  wire:model.defer="entidad.tfno" type="text" id="tfno" name="tfno" :value="old('tfno')" class="w-full"/>
                </div>
            </div>
            <div class="flex flex-col mx-2 space-y-4 md:space-y-0 md:flex-row md:space-x-4">
                <div class="w-full form-item">
                    <x-jet-label for="direccion">{{ __('Dirección') }}</x-jet-label>
                    <x-jet-input  wire:model.defer="entidad.direccion" type="text" id="direccion" name="direccion" :value="old('direccion')" class="w-full"/>
                </div>
                <div class="w-full form-item">
                    <x-jet-label for="codpostal">{{ __('C.P.') }}</x-jet-label>
                    <x-jet-input  wire:model.defer="entidad.codpostal" type="text" id="codpostal" name="codpostal" :value="old('codpostal')" class="w-full"/>
                </div>
                <div class="w-full form-item">
                    <x-jet-label for="localidad">{{ __('Localidad') }}</x-jet-label>
                    <x-jet-input  wire:model.defer="entidad.localidad" type="text" id="localidad" name="localidad" :value="old('localidad')" class="w-full"/>
                </div>
                <div class="w-full form-item">
                    <x-jet-label for="provincia">{{ __('Provincia') }}</x-jet-label>
                    <x-select wire:model.defer="entidad.provincia_id" selectname="provincia_id" class="w-full">
                        <option value="">-- choose --</option>
                        @foreach ($provincias as $provincia)
                        <option value="{{ $provincia->id }}">{{ $provincia->provincia }}</option>
                        @endforeach
                    </x-select>
                </div>
                <div class="w-full form-item">
                    <x-jet-label for="pais">{{ __('Pais') }}</x-jet-label>
                    <x-select wire:model.defer="entidad.pais_id" selectname="pais_id" class="w-full">
                        <option value="">-- choose --</option>
                        @foreach ($paises as $pais)
                            <option value="{{ $pais->id }}">{{ $pais->pais }}</option>
                        @endforeach
                    </x-select>
                </div>
            </div>
            <div class="flex flex-col mx-2 space-y-4 md:space-y-0 md:flex-row md:space-x-4">
                <div class="w-full form-item">
                    <div class="flex flex-wrap items-center gap-x-4">
                    <x-jet-label class="inline-flex items-center mt-3">
                        <x-input.checkbox wire:model.defer="entidad.favorito" class="w-4 h-4 text-yellow-500 form-checkbox"/><span class="ml-2 text-gray-700">{{ __('Favorito') }}</span>
                    </x-jet-label>
                    <x-jet-label class="inline-flex items-center mt-3">
                        <x-input.checkbox wire:model.defer="entidad.facturar" class="w-4 h-4 text-pink-500 form-checkbox"/><span class="ml-2 text-gray-700">{{ __('Facturar') }}</span>
                    </x-jet-label>
                    <x-jet-label class="inline-flex items-center mt-3">
                        <x-input.checkbox wire:model.defer="entidad.cliente" class="w-4 h-4 text-green-500 form-checkbox"/><span class="ml-2 text-gray-700">{{ __('Cliente') }}</span>
                    </x-jet-label>
                    <x-jet-label class="inline-flex items-center mt-3">
                        <x-input.checkbox wire:model.defer="entidad.proveedor" class="w-4 h-4 text-blue-500 form-checkbox"/><span class="ml-2 text-gray-700">{{ __('Proveedor') }}</span>
                    </x-jet-label>
                    <x-jet-label class="inline-flex items-center mt-3">
                        <x-input.checkbox wire:model.defer="entidad.contacto" class="w-4 h-4 text-purple-500 form-checkbox"/><span class="ml-2 text-gray-700">{{ __('Contacto') }}</span>
                    </x-jet-label>
                    <x-jet-label class="inline-flex items-center mt-3">
                        <x-input.checkbox wire:model.defer="entidad.enviar" class="w-4 h-4 text-red-400 -500 form-checkbox"/><span class="ml-2 text-gray-700">{{ __('Enviar') }}</span>
                    </x-jet-label>
                    <x-jet-label class="inline-flex items-center mt-3 md:ml-auto">
                        <span class="mr-2 text-gray-700">{{ __('Estado') }}</span>
                        <select wire:model.live="entidad.estado" class="py-1 text-sm border-gray-300 rounded-md">
                            <option value="">—</option>
                            @foreach (\App\Models\Entidad::ESTADOS as $k => $l)
                                <option value="{{ $k }}">{{ $l }}</option>
                            @endforeach
                        </select>
                    </x-jet-label>
                    </div>
                    @if ($estadoOriginal !== null && (string) ($entidad['estado'] ?? '') !== $estadoOriginal)
                        <div class="p-2 mt-2 text-xs border border-yellow-300 rounded-md bg-yellow-50" style="max-width:34rem">
                            Cambio de estado: «{{ \App\Models\Entidad::ESTADOS[(int) $estadoOriginal] ?? '—' }}» → «{{ \App\Models\Entidad::ESTADOS[(int) ($entidad['estado'] ?? 0)] ?? '—' }}».
                            Se anotará en el historial al guardar.
                            <div class="flex flex-wrap items-end gap-2 mt-1">
                                <label>Fecha<br><input type="date" wire:model="cambioFecha" class="py-1 text-sm border-gray-300 rounded-md"></label>
                                <label class="grow">Motivo<br><input type="text" wire:model="cambioMotivo" class="w-full py-1 text-sm border-gray-300 rounded-md" placeholder="motivo del cambio"></label>
                            </div>
                        </div>
                    @endif
                </div>
            </div>
            <hr class="my-2">
            <div class="px-2 mx-2 my-1 rounded-md bg-blue-50">
                <h3 class="font-semibold ">Datos Bancarios</h3>
            </div>
            <div class="grid grid-cols-1 gap-4 mx-2 md:grid-cols-7">
                <div class="w-full form-item">
                    <x-jet-label for="banco1" >{{ __('Banco 1') }}</x-jet-label>
                    <x-jet-input  wire:model.defer="entidad.banco1" type="text" id="banco1" name="banco1" :value="old('banco1')" class="w-full"/>
                </div>
                <div class="w-full form-item">
                    <x-jet-label for="iban1" >{{ __('Iban 1') }}</x-jet-label>
                    <x-jet-input  wire:model.defer="entidad.iban1" type="text" id="iban1" name="iban1" :value="old('iban1')" class="w-full"/>
                </div>
                <div class="w-full form-item">
                    <x-jet-label for="banco2" >{{ __('Banco 2') }}</x-jet-label>
                    <x-jet-input  wire:model.defer="entidad.banco2" type="text" id="banco2" name="banco2" :value="old('banco2')" class="w-full"/>
                </div>
                <div class="w-full form-item">
                    <x-jet-label for="iban2" >{{ __('Iban 2') }}</x-jet-label>
                    <x-jet-input  wire:model.defer="entidad.iban2" type="text" id="iban2" name="iban2" :value="old('iban2')" class="w-full"/>
                </div>
                <div class="w-full form-item">
                    <x-jet-label for="banco3" >{{ __('Banco 3') }}</x-jet-label>
                    <x-jet-input  wire:model.defer="entidad.banco3" type="text" id="banco3" name="banco3" :value="old('banco3')" class="w-full"/>
                </div>
                <div class="w-full form-item">
                    <x-jet-label for="iban3" >{{ __('Iban 3') }}</x-jet-label>
                    <x-jet-input  wire:model.defer="entidad.iban3" type="text" id="iban3" name="iban3" :value="old('iban3')" class="w-full"/>
                </div>
            </div>
            <hr class="my-2">
            <div class="px-2 mx-2 mt-2 mb-1 rounded-md bg-blue-50">
                <h3 class="font-semibold ">Envío de facturas por correo (Suma)</h3>
            </div>
            <div class="grid grid-cols-1 gap-4 mx-2 md:grid-cols-7">
                <div class="w-full form-item">
                    <x-jet-label class="inline-flex items-center mt-6">
                        <x-input.checkbox wire:model.defer="entidad.enviar_factura" class="w-4 h-4 form-checkbox"/><span class="ml-2 text-gray-700">Enviar factura</span>
                    </x-jet-label>
                </div>
                <div class="w-full form-item md:col-span-2">
                    <x-jet-label for="factura_mail">Para</x-jet-label>
                    <x-jet-input wire:model.defer="entidad.factura_mail" type="text" id="factura_mail" class="w-full" placeholder="uno@x.com; otro@x.com"/>
                    <x-jet-input-error for="entidad.factura_mail" class="mt-2" />
                </div>
                <div class="w-full form-item ">
                    <x-jet-label for="factura_cc">CC</x-jet-label>
                    <x-jet-input wire:model.defer="entidad.factura_cc" type="text" id="factura_cc" class="w-full" placeholder=""/>
                    <x-jet-input-error for="entidad.factura_cc" class="mt-2" />
                </div>
                <div class="w-full form-item ">
                    <x-jet-label for="factura_bcc">CCO</x-jet-label>
                    <x-jet-input wire:model.defer="entidad.factura_bcc" type="text" id="factura_bcc" class="w-full" placeholder=""/>
                    <x-jet-input-error for="entidad.factura_bcc" class="mt-2" />
                </div>
                <div class="w-full form-item ">
                    <x-jet-label for="factura_contacto">Contacto (saludo)</x-jet-label>
                    <x-jet-input wire:model.defer="entidad.factura_contacto" type="text" id="factura_contacto" class="w-full" placeholder=""/>
                    <x-jet-input-error for="entidad.factura_contacto" class="mt-2" />
                </div>
                <div class="w-full form-item">
                    <x-jet-label for="factura_sexo">Saludo</x-jet-label>
                    <select wire:model.defer="entidad.factura_sexo" id="factura_sexo" class="w-full text-sm border-gray-300 rounded-md">
                        <option value="">—</option><option value="M">Apreciado</option><option value="F">Apreciada</option><option value="X">Apreciados</option>
                    </select>
                </div>
            </div>
            <hr class="my-2">
            <div class="px-2 mx-2 mt-2 mb-1 rounded-md bg-blue-50">
                <h3 class="font-semibold ">Datos Facturación</h3>
            </div>
            <div class="grid grid-cols-1 gap-4 mx-2 md:grid-cols-7">
                <div class="grid grid-cols-1 gap-4 md:col-span-3 md:grid-cols-4">
                <div class="w-full form-item">
                    <x-jet-label for="tipoiva">{{ __('Iva') }}</x-jet-label>
                    <x-select wire:model.defer="entidad.tipoiva" class="w-full" selectname="tipoiva">
                        <option value="">-- choose --</option>
                        <option value="0.00">0%</option>
                        {{-- <option value="0.04">4%</option>
                        <option value="0.10">10%</option> --}}
                        <option value="0.21">21%</option>
                    </x-select>
                </div>
                <div class="w-full form-item">
                    <x-jet-label for="cicloimpuesto_id" >{{ __('Ciclo Impuesto') }}</x-jet-label>
                    <x-select wire:model.defer="entidad.cicloimpuesto_id" class="w-full" selectname="cicloimpuesto_id">
                        <option value="">-- choose --</option>
                        @foreach (App\Models\Entidad::CICLOS as $value=>$label)
                        <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </x-select>
                </div>
                <div class="w-full form-item">
                    <x-jet-label for="ciclofacturacion_id" >{{ __('Ciclo Fact.') }}</x-jet-label>
                    <x-select wire:model.defer="entidad.ciclofacturacion_id" class="w-full" selectname="ciclofacturacion_id">
                        <option value="">-- choose --</option>
                        @foreach (App\Models\Entidad::CICLOS as $value=>$label)
                        <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </x-select>
                </div>
                <div class="w-full form-item">
                    <x-jet-label for="metodopago_id">{{ __('Método Pago') }}</x-jet-label>
                    <x-select wire:model.defer="entidad.metodopago_id" class="w-full" selectname="metodopago_id">
                        <option value="">-- choose --</option>
                        @foreach ($metodopagos as $metodopago)
                        <option value="{{ $metodopago->id }}">{{ $metodopago->metodopagocorto }}</option>
                        @endforeach
                    </x-select>
                </div>
                </div>
                <div class="w-full form-item">
                    <x-jet-label for="suma_id">{{ __('Rpble.Suma') }}</x-jet-label>
                    <x-select wire:model.defer="entidad.suma_id" class="w-full" selectname="suma_id" :disabled="auth()->user()->can('entidades.altas') ? '' : 'disabled'">
                        <option value="">-- choose --</option>
                        @foreach ($sumas as $suma)
                        <option value="{{ $suma->id }}">{{ $suma->nombre }}</option>
                        @endforeach
                    </x-select>
                </div>
                <div class="w-full form-item">
                    <x-jet-label>{{ __('Reparto de la facturación') }}</x-jet-label>
                    @if ($entidad['id'] ?? null)
                        @livewire('reparto-entidad', ['entidadId' => $entidad['id']], key('reparto-'.$entidad['id']))
                    @else
                        <span class="text-sm text-gray-500">Guarda la ficha para repartir la facturación.</span>
                    @endif
                </div>
            </div>
            <div class="grid grid-cols-1 gap-4 mx-2 md:grid-cols-7">
                <div class="w-full form-item">
                    <x-jet-label for="codigo_empresa_sage" title="Código de esta empresa en SAGE (Suma = 1017). Va en la primera columna del Excel de importación de clientes y proveedores.">{{ __('Cód. empresa Sage') }}</x-jet-label>
                    <x-jet-input  wire:model.defer="entidad.codigo_empresa_sage" type="text" maxlength="10" id="codigo_empresa_sage" class="w-full"/>
                </div>
                <div class="w-full form-item">
                    <x-jet-label for="contrapartida" title="Contrapartida de SAGE para el Excel de importación de clientes/proveedores. En la ficha de Suma: la de sus clientes (705000). Vacía en el resto, salvo que se indique.">{{ __('Contrapartida') }}</x-jet-label>
                    <x-jet-input  wire:model.defer="entidad.contrapartida" type="text" maxlength="12" id="contrapartida" class="w-full"/>
                </div>
                <div class="w-full form-item">
                    <x-jet-label for="retencion" title="Código de retención de SAGE para las facturas de esta entidad (vacío = sin retención).">{{ __('Retención') }}</x-jet-label>
                    <x-select wire:model.defer="entidad.retencion" class="w-full" selectname="retencion">
                        <option value="">-- no --</option>
                        <option value="7">7 - 7%</option>
                        <option value="18">18 - 15%</option>
                        <option value="19">19 - 19%</option>
                    </x-select>
                    <x-jet-input-error for="retencion" class="mt-2" />
                </div>
                <div class="w-full form-item">
                    <x-jet-label for="persona_fj">{{ __('Persona física/jurídica') }}</x-jet-label>
                    <x-select wire:model.defer="entidad.persona_fj" class="w-full" selectname="persona_fj">
                        <option value="J">Jurídica</option>
                        <option value="F">Física</option>
                    </x-select>
                </div>
                <div class="w-full form-item">
                    <x-jet-label for="idioma">{{ __('Idioma') }}</x-jet-label>
                    <x-select wire:model.defer="entidad.idioma" class="w-full" selectname="idioma">
                        <option value="">-- choose --</option>
                        <option value="ES">Español</option>
                        <option value="CA">Catalán</option>
                        <option value="EN">Inglés</option>
                    </x-select>
                </div>
            </div>
            <div class="grid grid-cols-1 gap-4 mx-2 md:grid-cols-7">
                <div class="w-full form-item">
                    <x-jet-label for="digitos_cuenta" title="Cuántas cifras tienen las cuentas de proveedor y cliente en SAGE de esta empresa (Fashion 7, Neteges 9, el resto 6). Lo usan Facturas OCR, LeoyBra y Bancos para crear cuentas nuevas.">{{ __('Nº Dígitos Sage') }}</x-jet-label>
                    <x-jet-input  wire:model.defer="entidad.digitos_cuenta" type="number" min="6" max="12" id="digitos_cuenta" name="digitos_cuenta" class="w-full"/>
                    <x-jet-input-error for="digitos_cuenta" class="mt-2" />
                </div>
                {{-- Cuenta y código de cliente / de proveedor: solo los que tocan según las casillas Cliente y Proveedor (los 4 si es las dos cosas) --}}
                <div class="w-full form-item" x-show="Number($wire.entidad.cliente)" x-cloak>
                    <x-jet-label for="cuentacontable_cliente" >{{ __('Cta. contable cliente') }}</x-jet-label>
                    <x-jet-input  wire:model.defer="entidad.cuentacontable_cliente" type="number" id="cuentacontable_cliente" name="cuentacontable_cliente" class="w-full"/>
                    <x-jet-input-error for="cuentacontable_cliente" class="mt-2" />
                </div>
                <div class="w-full form-item" x-show="Number($wire.entidad.cliente)" x-cloak>
                    <x-jet-label for="codigo_cliente" >{{ __('Cód. cliente') }}</x-jet-label>
                    <x-jet-input  wire:model.defer="entidad.codigo_cliente" type="text" id="codigo_cliente" maxlength="20" class="w-full" title="Código de cliente (no es la cuenta contable)"/>
                    <x-jet-input-error for="codigo_cliente" class="mt-2" />
                </div>
                <div class="w-full form-item" x-show="Number($wire.entidad.proveedor)" x-cloak>
                    <x-jet-label for="cuentacontable_proveedor" >{{ __('Cta. contable proveedor') }}</x-jet-label>
                    <x-jet-input  wire:model.defer="entidad.cuentacontable_proveedor" type="number" id="cuentacontable_proveedor" name="cuentacontable_proveedor" class="w-full"/>
                    <x-jet-input-error for="cuentacontable_proveedor" class="mt-2" />
                </div>
                <div class="w-full form-item" x-show="Number($wire.entidad.proveedor)" x-cloak>
                    <x-jet-label for="codigo_proveedor" >{{ __('Cód. proveedor') }}</x-jet-label>
                    <x-jet-input  wire:model.defer="entidad.codigo_proveedor" type="text" id="codigo_proveedor" maxlength="20" class="w-full" title="Código de proveedor (no es la cuenta contable)"/>
                    <x-jet-input-error for="codigo_proveedor" class="mt-2" />
                </div>
                <div class="w-full form-item">
                    <x-jet-label for="grupo_id" >{{ __('Grupo') }}</x-jet-label>
                    <select wire:model="entidad.grupo_id" id="grupo_id" class="w-full text-xs text-gray-600 bg-white border-gray-300 rounded-md shadow-sm hover:border-gray-400 focus:outline-none" title="Grupo de empresas al que pertenece (vacío = ninguno). Sirve para agrupar y filtrar en Impuestos">
                        <option value="">— sin grupo —</option>
                        @foreach ($grupos as $gr)<option value="{{ $gr->id }}">{{ $gr->nombre }}</option>@endforeach
                        <option value="__nuevo">➕ Nuevo grupo…</option>
                    </select>
                    @if (($entidad['grupo_id'] ?? null) === '__nuevo')
                        <x-jet-input wire:model.defer="grupoNuevo" type="text" maxlength="60" class="w-full mt-1" placeholder="Nombre del nuevo grupo" autofocus/>
                    @endif
                </div>
                <div class="flex w-full gap-2">
                <div class="w-1/2 form-item">
                    <x-jet-label for="cnae" >{{ __('CNAE') }}</x-jet-label>
                    <x-jet-input  wire:model.defer="entidad.cnae" type="text" id="cnae" class="w-full" title="Uno o varios códigos CNAE"/>
                    <x-jet-input-error for="cnae" class="mt-2" />
                </div>
                <div class="w-1/2 form-item">
                    <x-jet-label for="epigrafe_iae" >{{ __('Epígrafe IAE') }}</x-jet-label>
                    <x-jet-input  wire:model.defer="entidad.epigrafe_iae" type="text" id="epigrafe_iae" class="w-full" title="Uno o varios epígrafes del IAE"/>
                    <x-jet-input-error for="epigrafe_iae" class="mt-2" />
                </div>
                </div>
            </div>
            <div class="grid grid-cols-1 gap-4 mx-2 md:grid-cols-7">
                <div class="w-full form-item">
                    <x-jet-label for="diafactura" >{{ __('Dia Factura') }}</x-jet-label>
                    <x-jet-input  wire:model.defer="entidad.diafactura" type="number" id="diafactura" name="diafactura" :value="old('diafactura')" class="w-full"/>
                    <x-jet-input-error for="diafactura" class="mt-2" />
                </div>
                <div class="w-full form-item">
                    <x-jet-label for="diavencimiento" >{{ __('Dia Vencimiento') }}</x-jet-label>
                    <x-jet-input  wire:model.defer="entidad.diavencimiento" type="number" id="diavencimiento" name="diavencimiento" :value="old('diavencimiento')" class="w-full"/>
                    <x-jet-input-error for="diavencimiento" class="mt-2" />
                </div>
                <div class="w-full form-item">
                    <x-jet-label for="referenciacliente" >{{ __('Ref.Cli') }}</x-jet-label>
                    <x-jet-input  wire:model.defer="entidad.referenciacliente" type="text" id="referenciacliente" name="referenciacliente" :value="old('referenciacliente')" class="w-full"/>
                    <x-jet-input-error for="referenciacliente" class="mt-2" />
                </div>
            </div>

            <div class="grid grid-cols-1 gap-4 mx-2 md:grid-cols-7">
                <div class="w-full form-item {{ $contactoId ? 'md:col-span-3' : 'md:col-span-5' }}">
                    <x-jet-label for="observaciones">{{ __('Observaciones') }}</x-jet-label>
                    <textarea wire:model.defer="entidad.observaciones" class="w-full text-xs border-gray-300 rounded-md" rows="3">{{ old('observaciones') }} </textarea>
                    <x-jet-input-error for="observaciones" class="mt-2" />
                </div>
                @if($contactoId)
                    <div class="flex-col items-center w-full md:col-span-2">
                        <x-jet-label class="p-0 m-0 ">{{ __('Observaciones del contacto') }}</x-jet-label>
                        <div class="mx-auto">
                            <x-jet-input  wire:model.defer="departamento" type="text" id="departamento" name="departamento" :value="old('departamento')" class="w-full " placeholder="{{ __('Departamento') }}"/>
                        </div>
                        <div class="mx-auto">
                            <x-jet-input  wire:model.defer="comentario" type="text" id="comentario" name="comentario" :value="old('comentario')" class="w-full" placeholder="{{ __('Comentarios') }}"/>
                        </div>
                    </div>
                @endif
            </div>

            <div class="flex mt-2 mb-2 ml-2 space-x-4">
                <div class="space-x-3">
                    <x-jet-button class="bg-blue-600">
                        {{ __('Guardar') }}
                    </x-jet-button>
                    <span
                        x-data="{ open: false }"
                        x-init="
                            @this.on('notify-saved', () => {
                                if (open === false) setTimeout(() => { open = false }, 2500);
                                open = true;
                            })
                        "
                    x-show.transition.out.duration.1000ms="open"
                    style="display: none;"
                    class="p-2 m-2 text-gray-500 rounded-lg bg-green-50"
                    >Saved!</span>
                    {{-- @if(session()->has('notify-saved'))
                    <span
                        x-data="{ open: true }"
                        x-init="setTimeout(()=>{open=false},2500)"
                        x-show.transition.duration.1000ms="open"
                        class="text-gray-500"
                        >Saved!</span>
                    @endif --}}
                    <x-jet-secondary-button  onclick="location.href = '{{ $volver }}'">{{ __('Volver') }}</x-jet-secondary-button>
                </div>
            </div>
                </fieldset>
        </form>
    </div>
</div>
