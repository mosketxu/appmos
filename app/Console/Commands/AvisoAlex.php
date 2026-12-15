<?php

namespace App\Console\Commands;

use App\Support\GraphMail;
use Illuminate\Console\Command;

/**
 * Avisos cortos del VPS a Alex (15-dic-2026): `php artisan aviso:alex "Asunto" "Texto"` (el texto, por stdin si se pasa «-»).
 * Lo usa el vigilante de corte de luz del despacho (Casa/AvisoLuz/vigilar_luz.py). Sale del buzón de GRAPH_SENDER y va a ese mismo buzón.
 */
class AvisoAlex extends Command
{
    protected $signature = 'aviso:alex {asunto} {texto=-}';

    protected $description = 'Manda un aviso corto por correo a Alex (buzón de GRAPH_SENDER)';

    public function handle(): int
    {
        $texto = $this->argument('texto');
        if ($texto === '-') {
            $texto = (string) stream_get_contents(STDIN);
        }
        $para = config('contabilidad.graph.sender');
        GraphMail::enviar($para, [$para], [], $this->argument('asunto'), $texto);
        $this->info("Enviado a {$para}.");

        return 0;
    }
}
