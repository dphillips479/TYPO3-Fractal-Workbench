<?php

declare(strict_types=1);

namespace Typo3Fractal\Documentation;

use InvalidArgumentException;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\ExternalLink\ExternalLinkExtension;
use League\CommonMark\Extension\Table\TableExtension;
use League\CommonMark\MarkdownConverter;
use League\CommonMark\Node\NodeIterator;
use League\CommonMark\Node\StringContainerInterface;
use League\CommonMark\Node\Inline\Newline;
use League\CommonMark\Node\Inline\Text;

final readonly class MarkdownRenderer
{
    public const MAX_INPUT_BYTES = 1_048_576;

    private MarkdownConverter $converter;

    public function __construct()
    {
        $environment = new Environment([
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 100,
            'max_delimiters_per_line' => 1000,
            'external_link' => [
                'internal_hosts' => [],
                'open_in_new_window' => false,
                'html_class' => '',
                'nofollow' => '',
                'noopener' => 'external',
                'noreferrer' => 'external',
            ],
        ]);
        $environment->addExtension(new CommonMarkCoreExtension());
        $environment->addExtension(new TableExtension());
        $environment->addExtension(new ExternalLinkExtension());
        $environment->addEventListener(DocumentParsedEvent::class, MarkdownUrlPolicy::enforce(...), 100);
        $this->converter = new MarkdownConverter($environment);
    }

    public function render(string $markdown): string
    {
        if (strlen($markdown) > self::MAX_INPUT_BYTES) {
            throw new InvalidArgumentException('Markdown documentation exceeds the 1 MiB input limit.');
        }
        if (preg_match('//u', $markdown) !== 1) {
            throw new InvalidArgumentException('Markdown documentation must contain valid UTF-8.');
        }

        return (string)$this->converter->convert($markdown);
    }
}

final class MarkdownUrlPolicy
{
    public static function enforce(DocumentParsedEvent $event): void
    {
        foreach (new NodeIterator($event->getDocument()) as $node) {
            if ($node instanceof Link && !self::isAllowed($node->getUrl(), false)) {
                $node->setUrl('javascript:blocked');
            }
            if ($node instanceof Image && !self::isAllowed($node->getUrl(), true)) {
                $node->replaceWith(new Text(self::imageAlt($node)));
            }
        }
    }

    private static function imageAlt(Image $image): string
    {
        $alt = '';
        foreach (new NodeIterator($image) as $node) {
            if ($node instanceof StringContainerInterface) {
                $alt .= $node->getLiteral();
            } elseif ($node instanceof Newline) {
                $alt .= "\n";
            }
        }

        return $alt;
    }

    private static function isAllowed(string $url, bool $image): bool
    {
        $normalized = html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $decoded = rawurldecode($normalized);
            if ($decoded === $normalized) {
                break;
            }
            $normalized = $decoded;
        }
        $normalized = preg_replace('/[\x00-\x20\x7f]+/', '', $normalized) ?? $normalized;
        if ($image && preg_match('~^data:image/(?:png|gif|jpeg|webp);~i', $normalized) === 1) {
            return true;
        }
        if (preg_match('/^([a-z][a-z0-9+.-]*):/i', $normalized, $matches) !== 1) {
            return true;
        }

        return in_array(strtolower($matches[1]), $image ? ['http', 'https'] : ['http', 'https', 'mailto'], true);
    }
}
