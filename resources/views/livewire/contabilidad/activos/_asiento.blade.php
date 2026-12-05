<div class="overflow-x-auto bg-white border rounded-lg shadow" style="max-width:62rem">
    <table class="w-full text-sm">
        <thead><tr>@foreach (['Cuenta', 'Concepto', 'Debe', 'Haber'] as $i => $t)<th style="{{ $th }}{{ $i >= 2 ? '; text-align:right' : '' }}">{{ $t }}</th>@endforeach</tr></thead>
        <tbody>
        @forelse ($lineas as $x)
            <tr><td style="{{ $td }}; font-weight:600">@if ($x['cuenta']){{ $x['cuenta'] }}@else<span style="color:#b91c1c">falta</span>@endif</td>
                <td style="{{ $td }}{{ $x['haber'] ? '; padding-left:2rem' : '' }}">{{ $x['concepto'] }}</td>
                <td style="{{ $num }}">{{ $eur($x['debe']) }}</td><td style="{{ $num }}">{{ $eur($x['haber']) }}</td></tr>
        @empty
            <tr><td colspan="4" class="p-4 text-center text-gray-500">{{ $nada }}</td></tr>
        @endforelse
        </tbody>
        @if ($lineas)<tfoot><tr class="font-bold bg-gray-50"><td colspan="2" style="{{ $td }}">Total</td><td style="{{ $num }}">{{ $eur(array_sum(array_column($lineas, 'debe'))) }}</td><td style="{{ $num }}">{{ $eur(array_sum(array_column($lineas, 'haber'))) }}</td></tr></tfoot>@endif
    </table>
</div>
