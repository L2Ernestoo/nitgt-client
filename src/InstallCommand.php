<?php

namespace Lc\Nit;

use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use SensitiveParameter;

final class InstallCommand extends Command
{
    protected $signature = 'nitgt:install
        {--token-stdin : Recibe una clave por entrada estándar}
        {--force : Reemplaza la configuración previa de NitGT sin preguntar}';

    protected $description = 'Verifica tu clave de NitGT y configura la aplicación en el archivo de entorno';

    private const URL = 'https://nit.macawsa.com';

    public function handle(Factory $http): int
    {
        $path = $this->laravel->environmentFilePath();
        if (is_link($path) || ! is_file($path) || ! is_readable($path) || ! is_writable($path) || ! is_writable(dirname($path)) || ($original = @file_get_contents($path)) === false) {
            $this->error('Se necesita un archivo de entorno local y escribible. Para entornos gestionados configura NITGT_URL y NITGT_TOKEN en el servidor.');

            return self::FAILURE;
        }

        $this->line('Servidor de NitGT · '.self::URL);
        if (preg_match('/^[ \t]*(?:export[ \t]+)?NITGT_(URL|TOKEN)[ \t]*=/m', $original)
            && ! $this->option('force') && (! $this->input->isInteractive() || ! $this->confirm('¿Reemplazar la URL y la clave de NitGT de este proyecto?'))) {
            $this->warn('Sin cambios. Para rotar la clave de forma automática usa --force.');

            return self::FAILURE;
        }
        if (! $this->option('token-stdin') && ! $this->input->isInteractive()) {
            $this->error('Usa --token-stdin para recibir la clave en modo no interactivo.');

            return self::FAILURE;
        }
        $this->line('Solicita al administrador una clave propia para esta aplicación y ambiente.');
        $token = trim($this->option('token-stdin') ? (string) stream_get_contents(STDIN, 1025) : (string) $this->secret('Clave API de NitGT', false));
        if (! preg_match('~^[a-zA-Z0-9_.|-]{1,1024}$~D', $token)) {
            $this->error('La clave está vacía o su formato no es válido.');

            return self::FAILURE;
        }

        try {
            $response = $http->acceptJson()->withToken($token)->withoutRedirecting()->connectTimeout(3)->timeout(12)->get(self::URL.'/api/v1/token');
        } catch (ConnectionException) {
            $this->error('No se pudo conectar a NitGT. El archivo sigue intacto.');

            return self::FAILURE;
        }

        if (! $response->ok()) {
            $this->error(match ($response->status()) {
                401,403 => 'La clave es inválida, venció o no tiene permiso de consulta.',
                429 => 'Demasiadas solicitudes. Vuelve a intentarlo más tarde.',
                default => 'El servidor de NitGT no pudo verificar la clave.',
            });

            return self::FAILURE;
        }

        $app = $response->json('data.application');
        $environment = $response->json('data.environment');
        if ($response->json('success') !== true || ! is_string($app) || ! preg_match('/^[a-zA-Z0-9_.-]{1,64}$/D', $app) || ! in_array($environment, ['test', 'production'], true)) {
            $this->error('Respuesta de verificación inesperada. Sin cambios.');

            return self::FAILURE;
        }

        if (! $this->save($path, $original, $token)) {
            $this->error('No se pudo actualizar el archivo. Revisa si cambió o si hay variables duplicadas o multilínea de NitGT.');

            return self::FAILURE;
        }
        $this->info('NitGT configurado para '.$app.' · '.($environment === 'test' ? 'PRUEBAS' : 'PRODUCCIÓN'));
        if ($this->laravel->configurationIsCached()) {
            $this->warn('Ejecuta php artisan config:cache para aplicar la configuración.');
        }

        return self::SUCCESS;
    }

    private function save(string $path, #[SensitiveParameter] string $original, #[SensitiveParameter] string $token): bool
    {
        $eol = str_contains($original, "\r\n") ? "\r\n" : "\n";
        $content = $original;
        foreach (['NITGT_URL' => self::URL, 'NITGT_TOKEN' => '"'.$token.'"', 'NITGT_TIMEOUT' => '12'] as $name => $value) {
            $pattern = '/^[ \t]*(?:export[ \t]+)?'.$name.'[ \t]*=([^\r\n]*)/m';
            $matches = preg_match_all($pattern, $content, $lines);
            if ($matches === 0) {
                $content .= ($content !== '' && ! str_ends_with($content, "\n") ? $eol : '').$name.'='.$value.$eol;
            } elseif ($matches !== 1) {
                return false;
            } elseif ($name !== 'NITGT_TIMEOUT') {
                $old = trim($lines[1][0]);
                if (! preg_match('~^(?:"[^"]*"|\'[^\']*\'|[^"\'\s#]*)\s*(?:#.*)?$~D', $old)) {
                    return false;
                }
                $content = preg_replace($pattern, $name.'='.$value, $content);
            }
        }

        // Un archivo temporal privado en el mismo directorio permite sustituirlo de forma atómica.
        $temp = @tempnam(dirname($path), '.nitgt-');
        if ($temp === false) {
            return false;
        }
        try {
            return dirname($temp) === realpath(dirname($path)) && @chmod($temp, 0600)
                && @file_put_contents($temp, $content, LOCK_EX) === strlen($content)
                && ! is_link($path) && @file_get_contents($path) === $original && @rename($temp, $path);
        } finally {
            if (is_file($temp)) {
                @unlink($temp);
            }
        }
    }
}
