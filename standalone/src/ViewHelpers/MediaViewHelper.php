<?php

declare(strict_types=1);

namespace Typo3Fractal\ViewHelpers;

use InvalidArgumentException;
use Typo3Fractal\Renderer\StandaloneViewHelperContext;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractTagBasedViewHelper;
use TYPO3Fluid\Fluid\Core\ViewHelper\TagBuilder;

final class MediaViewHelper extends AbstractTagBasedViewHelper
{
    public function initializeArguments(): void
    {
        parent::initializeArguments();
        $this->registerArgument('file', 'mixed', 'Data-only media fixture or configured file ID.', true);
        foreach (['width', 'height', 'fileExtension', 'loading', 'decoding'] as $name) {
            $this->registerArgument($name, 'string', 'Media ' . $name . '.');
        }
        $this->registerArgument('cropVariant', 'string', 'Prepared image crop variant.', false, 'default');
        $this->registerArgument('additionalConfig', 'array', 'HTML audio/video configuration.', false, []);
    }

    public function render(): string
    {
        $context = $this->renderingContext->getAttribute(StandaloneViewHelperContext::class);
        $file = $context->file($this->arguments['file']);
        $extension = strtolower(pathinfo(parse_url($file['url'], PHP_URL_PATH) ?? '', PATHINFO_EXTENSION));
        $mime = $file['mimeType'] ?? match ($extension) {
            'mp4' => 'video/mp4', 'webm' => 'video/webm', 'ogv' => 'video/ogg',
            'mp3' => 'audio/mpeg', 'ogg', 'oga' => 'audio/ogg', 'wav' => 'audio/wav',
            'png', 'jpg', 'jpeg', 'gif', 'svg', 'webp', 'avif' => 'image/' . $extension,
            default => '',
        };
        if (str_starts_with($mime, 'image/')) {
            $file = $context->image($this->arguments['file'], $this->arguments);
            $this->tag->setTagName('img');
            $this->tag->addAttribute('src', $file['url']);
            if (!array_key_exists('alt', $this->additionalArguments) && !array_key_exists('alt', $this->arguments['additionalAttributes'] ?? [])) {
                $this->tag->addAttribute('alt', $file['alternative'] ?? '');
            }
            foreach (['loading', 'decoding'] as $name) {
                if (($this->arguments[$name] ?? null) !== null) $this->tag->addAttribute($name, $this->arguments[$name]);
            }
        } elseif (str_starts_with($mime, 'audio/') || str_starts_with($mime, 'video/')) {
            $this->tag->setTagName(str_starts_with($mime, 'audio/') ? 'audio' : 'video');
            $options = ['controls' => true, ...$this->arguments['additionalConfig']];
            foreach ($options as $name => $value) {
                if (!in_array($name, ['controls', 'autoplay', 'loop', 'muted', 'playsinline', 'preload', 'poster'], true)) {
                    throw new InvalidArgumentException('Unsupported Standalone media option: ' . $name);
                }
                if ($name === 'poster') $value = $context->urls->safeUrl((string)$value);
                if ($value !== false && $value !== null && $value !== 0 && $value !== '0') {
                    $this->tag->addAttribute($name, in_array($name, ['preload', 'poster'], true) ? (string)$value : $name);
                }
            }
            $source = new TagBuilder('source');
            $source->addAttributes(['src' => $file['url'], 'type' => $mime]);
            $this->tag->setContent($source->render());
            $this->tag->forceClosingTag(true);
        } else {
            throw new InvalidArgumentException('Standalone media requires an image, audio or video fixture with a supported mimeType.');
        }
        foreach (['width', 'height'] as $name) {
            $dimension = $this->arguments[$name] ?? $file[$name] ?? null;
            if ($dimension !== null && $dimension !== '') $this->tag->addAttribute($name, $dimension);
        }
        return $this->tag->render();
    }
}
