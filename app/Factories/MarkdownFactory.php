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

namespace Fisharebest\Webtrees\Factories;

use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\CommonMark\CensusTableExtension;
use Fisharebest\Webtrees\CommonMark\XrefExtension;
use Fisharebest\Webtrees\Contracts\MarkdownFactoryInterface;
use Fisharebest\Webtrees\Tree;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\Autolink\AutolinkExtension;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\ExternalLink\ExternalLinkExtension;
use League\CommonMark\Extension\Table\TableExtension;
use League\CommonMark\MarkdownConverter;
use League\CommonMark\Node\Block\Document;
use League\CommonMark\Node\Block\Paragraph;
use League\CommonMark\Node\Inline\Newline;
use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Parser\Inline\NewlineParser;
use League\CommonMark\Renderer\Block\DocumentRenderer;
use League\CommonMark\Renderer\Block\ParagraphRenderer;
use League\CommonMark\Renderer\Inline\NewlineRenderer;
use League\CommonMark\Renderer\Inline\TextRenderer;
use League\CommonMark\Util\HtmlFilter;
use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;
use League\CommonMark\Util\HtmlElement;
use League\CommonMark\Util\RegexHelper;
use League\CommonMark\Util\Xml;

use function parse_url;
use function preg_replace;
use function str_starts_with;
use function strpos;
use function strtolower;
use function substr;
use function strip_tags;
use function strtr;

/**
 * Create a markdown converter.
 */
class MarkdownFactory implements MarkdownFactoryInterface
{
    // Commonmark uses the self-closing form of this tag, so we do the same for consistency.
    public const string BREAK = '<br />';

    protected const array CONFIG_AUTOLINK = [
        'allow_unsafe_links' => false,
        'html_input'         => HtmlFilter::ESCAPE,
        'renderer'           => [
            'soft_break' => self::BREAK,
        ],
        'external_link' => [
            'open_in_new_window' => true,
            'nofollow' => 'external',
            'noopener' => 'external',
            'noreferrer' => '',
        ],
    ];

    protected const array CONFIG_MARKDOWN = [
        'allow_unsafe_links' => false,
        'html_input'         => HtmlFilter::ESCAPE,
        'renderer'           => [
            'soft_break' => self::BREAK,
        ],
        'table'              => [
            'wrap' => [
                'enabled'    => true,
                'tag'        => 'div',
                'attributes' => [
                    'class' => 'table-responsive',
                ],
            ],
        ],
    ];

    /**
     * @param string    $markdown
     * @param Tree|null $tree
     *
     * @return string
     */
    public function autolink(string $markdown, Tree|null $tree = null): string
    {
        // Create a minimal commonmark processor - just add support for auto-links.
        $environment = new Environment(static::CONFIG_AUTOLINK);
        $environment->addInlineParser(new NewlineParser());
        $environment->addRenderer(Document::class, new DocumentRenderer());
        $environment->addRenderer(Paragraph::class, new ParagraphRenderer());
        $environment->addRenderer(Text::class, new TextRenderer());
        // *** Mod 27.12.26: Geschuetzte Links nur fuer angemeldete Benutzer vollstaendig.
        $environment->addRenderer(Link::class, new ExternalLinkRenderer(logged_in: Auth::check()));
        $environment->addRenderer(Newline::class, new NewlineRenderer());
        $environment->addExtension(new AutolinkExtension());
        $environment->addExtension(new ExternalLinkExtension());

        // Optionally create links to other records.
        if ($tree instanceof Tree) {
            $environment->addExtension(new XrefExtension($tree));
        }

        $converter = new MarkDownConverter($environment);

        $html = $converter->convert($markdown)->getContent();

        // We should only have certain tags.  Make sure of this.
        $html = strip_tags($html, ['a', 'br', 'p']);

        // The markdown convert adds newlines, but not in a documented way.  Safest to ignore them.
        return strtr($html, ["\n"   => '']);
    }

    /**
     * @param string    $markdown
     * @param Tree|null $tree
     *
     * @return string
     */
    public function markdown(string $markdown, Tree|null $tree = null): string
    {
        $environment = new Environment(static::CONFIG_MARKDOWN);
        $environment->addExtension(new CommonMarkCoreExtension());
        $environment->addExtension(new TableExtension());

        // Convert webtrees 1.x style census tables to commonmark format.
        $environment->addExtension(new CensusTableExtension());

        // Optionally create links to other records.
        if ($tree instanceof Tree) {
            $environment->addExtension(new XrefExtension($tree));
        }

        $converter = new MarkDownConverter($environment);

        $html = $converter->convert($markdown)->getContent();

        // The markdown convert adds newlines, but not in a documented way.  Safest to ignore them.
        return strtr($html, ["\n"   => '']);
    }
}

final class ExternalLinkRenderer implements NodeRendererInterface
{
    // *** Mod 27.12.26: Links, deren Teil hinter dem Praefix nur angemeldete Benutzer sehen.
    // Bots rufen sonst z. B. ancestry-Sharing-Links auf, die dadurch ablaufen.
    // Eintraege ohne Schema und ohne www.
    private const array PROTECTED_LINKS = [
        'ancestry.de/sharing/',
    ];

    public function __construct(private readonly bool $logged_in)
    {
    }

    /**
     * @param Link $node
     *
     * {@inheritDoc}
     *
     * @psalm-suppress MoreSpecificImplementedParamType
     */
    public function render(Node $node, ChildNodeRendererInterface $childRenderer)
    {
        Link::assertInstanceOf($node);

        $attrs = $node->data->get('attributes');
        $url   = $node->getUrl();
        $text  = $this->shortenUrl($url);

        // *** Mod 27.12.26: Nicht angemeldet erscheint ein geschuetzter Link nur bis zum
        // Praefix und als Text ohne Link, damit kein Aufruf auf einer 404-Seite endet.
        if (!$this->logged_in) {
            $prefix = $this->protectedPrefix($url);

            if ($prefix !== '') {
                return Xml::escape($prefix);
            }
        }

        if (!(RegexHelper::isLinkPotentiallyUnsafe($url))) {
            $attrs['href'] = $url;
        }

        if (($title = $node->getTitle()) !== null) {
            $attrs['title'] = $title;
        }

        if (isset($attrs['target']) && $attrs['target'] === '_blank' && !isset($attrs['rel'])) {
            $attrs['rel'] = 'noopener noreferrer';
        }

        return new HtmlElement('a', $attrs, $text);
    }

    /**
     * *** Mod 27.12.26: Liefert die Adresse bis zum Ende des passenden Eintrags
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
     * *** Mod 27.12.26: Linktext ist Schema und Host. Ersetzt den gierigen Regex,
     * der erst beim letzten / oder ? abgeschnitten hat.
     */
    private function shortenUrl(string $url): string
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
