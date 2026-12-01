<x-app-layout>
    <div class="p-2">
        <div class="max-w-full mx-auto">
            <div class="overflow-hidden bg-gray-50 sm:rounded-lg">
                @livewire('contabilidad.facturacion-pdf', ['solo' => 'Balerga'])
            </div>
        </div>
    </div>
</x-app-layout>
