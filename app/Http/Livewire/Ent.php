<?php

namespace App\Http\Livewire;

use App\Models\{Entidad,MetodoPago,Pais,Provincia,Suma, ContactoEntidad, };
use Livewire\Component;
use Illuminate\Validation\Rule;


class Ent extends Component
{
    public $entidad;
    public $contacto;
    public $contactoId;
    public $departamento;
    public $comentario;
    public $ruta="entidad.edit";

    public $showPlanModal=false;

    // Historial (entidad_historico): estado de partida, fecha/motivo del cambio de estado y comentario nuevo
    public $estadoOriginal=null;
    public $cambioFecha='';
    public $cambioMotivo='';

    /** A dónde vuelve «Volver»: el listado de Entidades con la búsqueda y filtros con que se salió. */
    public $volver='';


    protected function rules()
    {
        return [
            'contactoId'=>'nullable',
            'departamento'=>'nullable',
            'comentario'=>'nullable',
            'contactoId'=>'nullable',
            'contacto.id'=>'nullable',
            'contacto.entidad'=>'nullable',
            'entidad.id'=>'nullable',
            'entidad.entidad'=>'required',
            'entidad.nif'=>'nullable|max:12',
            'entidad.direccion'=>'nullable',
            'entidad.codpostal'=>'max:10|nullable',
            'entidad.localidad'=>'nullable',
            'entidad.provincia_id'=>'nullable',
            'entidad.pais_id'=>'nullable',
            'entidad.tfno'=>'nullable',
            'entidad.emailgral'=>'nullable',
            'entidad.emailadm'=>'nullable',
            'entidad.enviar_factura'=>'nullable',
            'entidad.factura_mail'=>'nullable|string|max:500',
            'entidad.factura_cc'=>'nullable|string|max:500',
            'entidad.factura_bcc'=>'nullable|string|max:500',
            'entidad.factura_contacto'=>'nullable|string|max:150',
            'entidad.factura_sexo'=>'nullable|in:,F,M,X',
            'entidad.web'=>'nullable',
            'entidad.cliente'=>'nullable',
            'entidad.proveedor'=>'nullable',
            'entidad.contacto'=>'nullable',
            'entidad.cicloimpuesto_id'=>'nullable',
            'entidad.ciclofacturacion_id'=>'nullable',
            'entidad.metodopago_id'=>'nullable',
            'entidad.estado'=>'nullable',
            'entidad.facturar'=>'nullable',
            'entidad.enviar'=>'nullable',
            'entidad.idioma'=>'nullable',
            'entidad.banco1'=>'nullable',
            'entidad.banco2'=>'nullable',
            'entidad.banco3'=>'nullable',
            'entidad.iban1'=>'nullable',
            'entidad.iban2'=>'nullable',
            'entidad.iban3'=>'nullable',
            'entidad.diafactura'=>'numeric|nullable',
            'entidad.diavencimiento'=>'numeric|nullable',
            'entidad.referenciacliente'=>'nullable',
            'entidad.tipoiva'=>'numeric|required',
            'entidad.suma_id'=>'nullable',
            'entidad.favorito'=>'nullable',
            'entidad.observaciones'=>'nullable',
            'entidad.cuentacontable_cliente'=>'numeric|nullable',
            'entidad.digitos_cuenta'=>'nullable|integer|between:6,12',
            'entidad.codigo_empresa_sage'=>'nullable|string|max:10',
            'entidad.contrapartida'=>'nullable|string|max:12',
            'entidad.retencion'=>'nullable|in:7,18,19',
            'entidad.persona_fj'=>'nullable|in:F,J',
            'entidad.codigo_cliente'=>'nullable|max:20',
            'entidad.codigo_proveedor'=>'nullable|max:20',
            'entidad.cuentacontable_proveedor'=>'numeric|nullable',
            'entidad.alias'=>'nullable|string|max:255',
            'entidad.cnae'=>'nullable|string|max:255',
            'entidad.epigrafe_iae'=>'nullable|string|max:255',
        ];
    }

    public function mount(Entidad $entidad, Entidad $contacto,$ruta)
    {
        $this->entidad=array_merge(
            array_fill_keys($entidad->getFillable(), null),
            ['id' => $entidad->id],
            $entidad->toArray()
        );
        if (! $entidad->id && empty($this->entidad['suma_id'])) {
            $this->entidad['suma_id'] = \App\Models\Suma::porDefectoEntidadNueva();
        }
        $this->contacto=$contacto;
        $this->ruta=$ruta;
        $this->estadoOriginal = $entidad->id ? (string) $entidad->estado : null;
        $this->cambioFecha = now()->toDateString();
        $anterior = url()->previous();
        $this->volver = str_starts_with($anterior, route('entidades')) ? $anterior : route('entidades');
    }

    /** Grupo nuevo escrito en el desplegable «➕ Nuevo grupo…» (se crea al guardar; si ya existe con ese nombre se usa el existente). */
    public string $grupoNuevo = '';

    public function render(){
        $entidad=$this->entidad;
        $contacto=$this->contacto;
        $this->contactoId=$contacto->id;

        $entidadModel = ($this->entidad['id'] ?? null) ? Entidad::find($this->entidad['id']) : new Entidad();

        $metodopagos=MetodoPago::all();
        $sumas=Suma::all();
        $provincias=Provincia::all();
        $paises=Pais::all();
        $grupos=\App\Models\EntidadGrupo::orderBy('nombre')->get();
        return view('livewire.ent',compact('metodopagos','sumas','provincias','paises','entidadModel','grupos'));
    }

    protected function resolverGrupo(): ?int
    {
        $g = $this->entidad['grupo_id'] ?? null;
        if ($g === '__nuevo') {
            $g = \App\Models\EntidadGrupo::buscarOCrear($this->grupoNuevo)?->id;
            $this->entidad['grupo_id'] = $g;
            $this->grupoNuevo = '';
        }

        return $g ? (int) $g : null;
    }

    public function save()
    {
        $existe = $this->entidad['id'] ?? null;
        if (! $existe && empty($this->entidad['suma_id'])) {
            $this->entidad['suma_id'] = \App\Models\Suma::porDefectoEntidadNueva();
        }
        abort_unless(auth()->user()?->can($existe ? 'entidades.editar' : 'entidades.altas'), 403);
        if ($existe) {
            $actual = Entidad::find($existe);
            abort_unless((bool) $actual, 403);   // solo las suyas
            if (! auth()->user()->can('entidades.altas')) {
                $this->entidad['suma_id'] = $actual->suma_id;   // el responsable decide quién ve el cliente: solo Admin/Suma
            }
        }
        if(!($this->entidad['facturar'] ?? null)) $this->entidad['facturar']=false;
        if(!($this->entidad['enviar'] ?? null)) $this->entidad['enviar']=false;
        if(!($this->entidad['iva'] ?? null)) $this->entidad['iva']='0.21';
        if($this->entidad['id'] ?? null){
            $i=$this->entidad['id'];
            $this->validate([
                'entidad.entidad'=>[
                    'required',
                    Rule::unique('entidades','entidad')->ignore($this->entidad['id'])],
                'entidad.nif'=>['nullable',
                    'max:12',
                    Rule::unique('entidades','nif')->ignore($this->entidad['id'])],
                ]
            );
            $mensaje=$this->entidad['entidad'] . " actualizada satisfactoriamente";
        }else{
            $this->validate([
                'entidad.entidad'=>'required|unique:entidades,entidad',
                    'entidad.nif'=>'nullable|max:12|unique:entidades,nif',
                ]
            );
            $i=$this->entidad['id'] ?? null;
            $mensaje=$this->entidad['entidad'] . " creada satisfactoriamente";
        }

        $ent=Entidad::updateOrCreate([
            'id'=>$i
            ],
            [
            'entidad'=>$this->entidad['entidad'],
            'nif'=>$this->entidad['nif'],
            'direccion'=>$this->entidad['direccion'],
            'codpostal'=>$this->entidad['codpostal'],
            'localidad'=>$this->entidad['localidad'],
            'provincia_id'=>$this->entidad['provincia_id'],
            'pais_id'=>$this->entidad['pais_id'],
            'tfno'=>$this->entidad['tfno'],
            'emailgral'=>$this->entidad['emailgral'],
            'emailadm'=>$this->entidad['emailadm'],
            'enviar_factura'=>(bool) ($this->entidad['enviar_factura'] ?? false),
            'factura_mail'=>trim((string) ($this->entidad['factura_mail'] ?? '')) ?: null,
            'factura_cc'=>trim((string) ($this->entidad['factura_cc'] ?? '')) ?: null,
            'factura_bcc'=>trim((string) ($this->entidad['factura_bcc'] ?? '')) ?: null,
            'factura_contacto'=>trim((string) ($this->entidad['factura_contacto'] ?? '')) ?: null,
            'factura_sexo'=>($this->entidad['factura_sexo'] ?? '') ?: null,
            'web'=>$this->entidad['web'],
            'cliente'=>(bool) ($this->entidad['cliente'] ?? false),
            'proveedor'=>(bool) ($this->entidad['proveedor'] ?? false),
            'contacto'=>(bool) ($this->entidad['contacto'] ?? false),
            'cicloimpuesto_id'=>$this->entidad['cicloimpuesto_id'],
            'ciclofacturacion_id'=>$this->entidad['ciclofacturacion_id'],
            'metodopago_id'=>$this->entidad['metodopago_id'],
            'estado'=>($this->entidad['estado'] ?? '') === '' ? null : $this->entidad['estado'],
            'facturar'=>$this->entidad['facturar'],
            'enviar'=>$this->entidad['enviar'],
            'idioma'=>$this->entidad['idioma'],
            'banco1'=>$this->entidad['banco1'],
            'banco2'=>$this->entidad['banco2'],
            'banco3'=>$this->entidad['banco3'],
            'iban1'=>$this->entidad['iban1'],
            'iban2'=>$this->entidad['iban2'],
            'iban3'=>$this->entidad['iban3'],
            'diafactura'=>$this->entidad['diafactura'],
            'diavencimiento'=>$this->entidad['diavencimiento'],
            'referenciacliente'=>$this->entidad['referenciacliente'],
            'tipoiva'=>$this->entidad['tipoiva'],
            'suma_id'=>$this->entidad['suma_id'],
            'favorito'=>$this->entidad['favorito'],
            'observaciones'=>$this->entidad['observaciones'],
            'cuentacontable_cliente'=>$this->entidad['cuentacontable_cliente'],
            'digitos_cuenta'=>($this->entidad['digitos_cuenta'] ?? null) !== '' ? ($this->entidad['digitos_cuenta'] ?? null) : null,
            'codigo_cliente'=>$this->entidad['codigo_cliente'] ?? null,
            'codigo_proveedor'=>($this->entidad['codigo_proveedor'] ?? null) !== '' ? ($this->entidad['codigo_proveedor'] ?? null) : null,
            'cuentacontable_proveedor'=>($this->entidad['cuentacontable_proveedor'] ?? null) !== '' ? ($this->entidad['cuentacontable_proveedor'] ?? null) : null,
            'codigo_empresa_sage'=>trim((string) ($this->entidad['codigo_empresa_sage'] ?? '')) ?: null,
            'contrapartida'=>trim((string) ($this->entidad['contrapartida'] ?? '')) ?: null,
            'retencion'=>($this->entidad['retencion'] ?? '') !== '' ? $this->entidad['retencion'] : null,
            'persona_fj'=>(($this->entidad['persona_fj'] ?? null) === 'F') ? 'F' : 'J',
            'alias'=>trim((string) ($this->entidad['alias'] ?? '')) ?: null,
            'grupo_id'=>$this->resolverGrupo(),
            'cnae'=>$this->entidad['cnae'] ?? null,
            'epigrafe_iae'=>$this->entidad['epigrafe_iae'] ?? null,
            ]
        );
        if(!($this->entidad['id'] ?? null)){
            $this->entidad['id']=$ent->id;
        } elseif ($this->estadoOriginal !== null && (string) $this->entidad['estado'] !== $this->estadoOriginal && $this->entidad['estado'] !== null && $this->entidad['estado'] !== '') {
            $ent->registrarEstado((int) $this->estadoOriginal, (int) $this->entidad['estado'], $this->cambioFecha ?: null, $this->cambioMotivo);
            $this->cambioFecha = now()->toDateString();
            $this->cambioMotivo = '';
        }
        $this->estadoOriginal = (string) $ent->estado;

        if($this->contactoId){
            ContactoEntidad::create([
                 'contacto_id'=>$this->entidad['id'],
                 'entidad_id'=>$this->contactoId,
                 'departamento'=>$this->departamento,
                 'comentarios'=>$this->comentario,
            ]);
            $this->dispatch('notify', 'Contacto añadido con éxito');
        }
        $this->dispatch('notify-saved');
    }

}
