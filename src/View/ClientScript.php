<?php

declare(strict_types=1);

namespace voku\AgentUi\View;

use RuntimeException;

/**
 * The single owner of the one piece of JavaScript this control plane ships.
 *
 * The layout inlines the script and {@see \voku\AgentUi\Http\Response} allows
 * it through the Content-Security-Policy by hash. Both answers come from here
 * because they were once spelled independently, and the policy silently
 * refused to execute the script on every page: the Copy buttons rendered,
 * focused and did nothing at all.
 */
final class ClientScript
{
    private static ?string $code = null;

    private static ?string $graphLibrary = null;

    /** The inline script body, without its surrounding `<script>` element. */
    public static function code(): string
    {
        if (self::$code === null) {
            $code = file_get_contents(__DIR__ . '/client.js');
            if ($code === false) {
                throw new RuntimeException('Unable to read the bundled client script.');
            }
            self::$code = $code;
        }

        return self::$code;
    }

    /**
     * The bundled graph library, inlined only by the page that draws a graph.
     *
     * It is ~370 KB. Prepended to {@see code()} it rode along on every page of
     * the control plane although only the workflow progress view uses it.
     */
    public static function graphLibrary(): string
    {
        if (self::$graphLibrary === null) {
            $path = __DIR__ . '/vendor/cytoscape.min.js';
            $library = is_file($path) ? file_get_contents($path) : '';
            self::$graphLibrary = is_string($library) ? $library : '';
        }

        return self::$graphLibrary;
    }

    /**
     * The English texts the script shows, in source order: the literal first argument
     * of every `translate(...)` call in client.js.
     *
     * @return list<string>
     */
    public static function texts(): array
    {
        return self::textsIn(self::code());
    }

    /**
     * The literal first arguments of the `translate(...)` calls in $code. A call whose
     * text is not a literal is refused: no list could name the text it shows.
     *
     * @return list<string>
     */
    public static function textsIn(string $code): array
    {
        $texts = [];
        $offset = 0;
        while (preg_match('/(?<![\w.$])translate\(/', $code, $call, PREG_OFFSET_CAPTURE, $offset) === 1) {
            $start = $call[0][1];
            $offset = $start + strlen($call[0][0]);
            if (str_ends_with(substr($code, 0, $start), 'function ')) {
                continue;
            }
            if (preg_match("/\\G'((?:[^'\\\\\\n]|\\\\.)*)'/", $code, $literal, 0, $offset) !== 1) {
                throw new RuntimeException('client.js passes a non-literal text to translate() at byte ' . $start . '.');
            }
            $texts[] = stripcslashes($literal[1]);
        }

        return array_values(array_unique($texts));
    }

    /**
     * The JSON the layout puts in a data block before the script: each of the script's texts
     * that $translate renders differently from its English source. Empty when nothing
     * differs, as for English, so such a page renders no block at all.
     *
     * @param callable(string): string $translate the page language's translation of an English text
     */
    public static function translationsJson(callable $translate): string
    {
        $translations = [];
        foreach (self::texts() as $english) {
            $translated = $translate($english);
            if ($translated !== $english) {
                $translations[$english] = $translated;
            }
        }

        return $translations === []
            ? ''
            : json_encode($translations, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /** The exact `script-src` source expressions that permit the shipped scripts. */
    public static function cspSource(): string
    {
        $sources = [self::hashSource(self::code())];
        if (self::graphLibrary() !== '') {
            $sources[] = self::hashSource(self::graphLibrary());
        }

        return implode(' ', $sources);
    }

    private static function hashSource(string $script): string
    {
        return "'sha256-" . base64_encode(hash('sha256', $script, true)) . "'";
    }
}
