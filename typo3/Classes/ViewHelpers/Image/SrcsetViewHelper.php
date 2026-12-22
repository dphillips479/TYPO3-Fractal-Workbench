<?php

declare(strict_types=1);

namespace DPhillips\Typo3Fractal\ViewHelpers\Image;

use TYPO3\CMS\Core\Imaging\ImageManipulation\CropVariantCollection;
use TYPO3\CMS\Extbase\Service\ImageService;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/** Native compatibility implementation for Core releases before14.2. */
final class SrcsetViewHelper extends AbstractViewHelper
{
    public function __construct(private readonly ImageService $images) {}

    public function initializeArguments(): void
    {
        $this->registerArgument('image', 'mixed', 'A native TYPO3 file.');
        $this->registerArgument('srcset', 'string', 'Width or density descriptors.', true);
        $this->registerArgument('referenceWidth', 'int', 'Base width for density descriptors.');
        $this->registerArgument('crop', 'mixed', 'Override native image crop.');
        $this->registerArgument('cropVariant', 'string', 'Native crop variant.', false, 'default');
        $this->registerArgument('fileExtension', 'string', 'Processed file extension.');
        $this->registerArgument('absolute', 'bool', 'Generate absolute URLs.', false, false);
    }

    public function getContentArgumentName(): string
    {
        return 'image';
    }

    public function render(): string
    {
        $image = $this->images->getImage('', $this->renderChildren(), false);
        $crop = $this->arguments['crop'] ?? ($image->hasProperty('crop') ? $image->getProperty('crop') : '');
        $collection = CropVariantCollection::create(is_array($crop) ? json_encode($crop, JSON_THROW_ON_ERROR) : (string)$crop);
        $area = $collection->getCropArea($this->arguments['cropVariant']);
        $descriptors = explode(',', $this->arguments['srcset']);
        if (count($descriptors) > 32) {
            throw new \InvalidArgumentException('At most32 srcset candidates are supported.');
        }
        $urls = [];
        $seen = [];
        $type = null;
        foreach ($descriptors as $descriptor) {
            if (!preg_match('/^([0-9]+(?:\.[0-9]+)?)([wx])$/D', trim($descriptor), $match) || (float)$match[1] <= 0) {
                throw new \InvalidArgumentException('srcset requires positive width or density descriptors.');
            }
            $currentType = $match[2];
            if ($currentType === 'w' && str_contains($match[1], '.')) {
                throw new \InvalidArgumentException('Width descriptors require integer pixels.');
            }
            if (($type !== null && $type !== $currentType) || isset($seen[(string)(float)$match[1]])) {
                throw new \InvalidArgumentException('srcset descriptors must be unique and use one type.');
            }
            $type = $currentType;
            $seen[(string)(float)$match[1]] = true;
            $width = (float)$match[1] * ($type === 'x' ? (int)($this->arguments['referenceWidth'] ?? 0) : 1);
            if ($width < 1 || $width > 999999) {
                throw new \InvalidArgumentException('Density descriptors require a positive referenceWidth within the processing limits.');
            }
            $processed = $this->images->applyProcessingInstructions($image, [
                'width' => (int)round($width),
                'crop' => $area->isEmpty() ? null : $area->makeAbsoluteBasedOnFile($image),
                'fileExtension' => $this->arguments['fileExtension'],
            ]);
            $url = $this->images->getImageUri($processed, (bool)$this->arguments['absolute']);
            $urls[] = $url . ' ' . ($type === 'w' ? $processed->getProperty('width') . 'w' : trim($descriptor));
        }
        return implode(', ', array_unique($urls));
    }
}
