<?php

declare(strict_types=1);

namespace SmartPark\Services;

use HTMLPurifier;
use HTMLPurifier_Config;

/**
 * Sanitizacija HTML-a iz uređivača obogaćenog teksta (HTMLPurifier, bijela lista).
 * Uklanja skripte, stilove, on* atribute i opasne poveznice (npr. javascript:).
 */
final class HtmlSanitizer
{
    public const DOPUSTENO = 'p,br,strong,b,em,i,u,s,ul,ol,li,h2,h3,h4,blockquote,a[href]';

    private ?HTMLPurifier $purifier = null;

    public function __construct(private readonly ?string $cacheMapa = null)
    {
    }

    public function ocisti(string $html): string
    {
        if ($this->purifier === null) {
            $config = HTMLPurifier_Config::createDefault();
            $config->set('Core.Encoding', 'UTF-8');
            $config->set('HTML.Doctype', 'HTML 4.01 Transitional');
            $config->set('HTML.Allowed', self::DOPUSTENO);
            $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true]);
            $config->set('AutoFormat.RemoveEmpty', true);
            if ($this->cacheMapa !== null) {
                $config->set('Cache.SerializerPath', $this->cacheMapa);
            } else {
                $config->set('Cache.DefinitionImpl', null);
            }
            $this->purifier = new HTMLPurifier($config);
        }

        return trim($this->purifier->purify($html));
    }

    /** Ima li HTML vidljivog teksta (nakon sanitizacije)? */
    public static function imaTeksta(string $html): bool
    {
        return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')) !== '';
    }
}
