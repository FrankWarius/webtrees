<?php

/**
 * webtrees: online genealogy
 * Copyright (C) 2026 webtrees development team
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

declare(strict_types=1);

namespace Fisharebest\Webtrees\CommonMark;

use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;
use League\CommonMark\Util\HtmlElement;
use League\CommonMark\Util\RegexHelper;
use League\CommonMark\Util\Xml;
use Stringable;

use function parse_url;
use function preg_replace;
use function str_starts_with;
use function strpos;
use function strtolower;
use function substr;

/**
 * *** Mod 25.12.26: new file.
 *
 * Renderer für Link-Knoten. Verhält sich wie der Standard-Renderer, zeigt als
 * Linktext aber nicht die vollständige Adresse, sondern nur Schema und Host.
 * *** Mod 28.12.26: Linktext wie in 2.2 nur Schema und Host, geschützte Links, Backport aus 2.2.8-mod.
 */
final class ShortLinkRenderer implements NodeRendererInterface
{
    // *** Mod 28.12.26: Links, deren Teil hinter dem Präfix nur angemeldete Benutzer sehen.
    // Bots rufen sonst z. B. ancestry-Sharing-Links auf, die dadurch ablaufen.
    // Einträge ohne Schema und ohne www.
    private const array PROTECTED_LINKS = [
        'ancestry.de/sharing/',
    ];

    public function __construct(private readonly bool $logged_in)
    {
    }

    public function render(Node $node, ChildNodeRendererInterface $childRenderer): Stringable|string|null
    {
        Link::assertInstanceOf($node);

        /** @var Link $node */
        $attribute = $node->data->get('attributes');

        // *** Mod 28.12.26: Nicht angemeldet erscheint ein geschützter Link nur bis zum
        // Präfix und als Text ohne Link, damit kein Aufruf auf einer 404-Seite endet.
        if (!$this->logged_in) {
            $prefix = $this->protectedPrefix($node->getUrl());

            if ($prefix !== '') {
                return Xml::escape($prefix);
            }
        }

        if (!RegexHelper::isLinkPotentiallyUnsafe($node->getUrl())) {
            $attribute['href'] = $node->getUrl();
        }

        $titel = $node->getTitle();

        if ($titel !== null) {
            $attribute['title'] = $titel;
        }

        // Beim Öffnen in einem neuen Fenster gehört rel gesetzt, falls die
        // Extension es nicht schon getan hat.
        if (($attribute['target'] ?? null) === '_blank' && !isset($attribute['rel'])) {
            $attribute['rel'] = 'noopener noreferrer';
        }

        return new HtmlElement('a', $attribute, $this->shortenUrlToBasePath($node->getUrl()));
    }

    /**
     * *** Mod 28.12.26: Liefert die Adresse bis zum Ende des passenden Eintrags
     * aus PROTECTED_LINKS, sonst einen leeren Text.
     */
    private function protectedPrefix(string $url): string
    {
        $parts = parse_url($url);

        if ($parts === false || !isset($parts['scheme'], $parts['host'])) {
            return '';
        }

        $host    = preg_replace('/^www\./i', '', $parts['host']);
        $address = strtolower($host . ($parts['path'] ?? '/'));

        foreach (self::PROTECTED_LINKS as $entry) {
            if (str_starts_with($address, strtolower($entry))) {
                return $parts['scheme'] . '://' . $parts['host'] . substr($entry, strpos($entry, '/'));
            }
        }

        return '';
    }

    /**
     * *** Mod 28.12.26: Linktext ist Schema und Host, wie in 2.2.
     * Lässt sich die Adresse nicht zerlegen, bleibt sie unverändert.
     */
    private function shortenUrlToBasePath(string $url): string
    {
        $parts = parse_url($url);

        if ($parts === false || !isset($parts['scheme'], $parts['host'])) {
            return $url;
        }

        if (($parts['path'] ?? '/') === '/' && !isset($parts['query']) && !isset($parts['fragment'])) {
            return $url;
        }

        return $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '') . '/';
    }
}
