<?php

declare(strict_types=1);

namespace DPhillips\Typo3Fractal\Content;

/** A Core error placeholder must never count as a configured component renderer. */
final readonly class NativeContentRendererDefinition
{
    /** @param array<string, mixed> $setup
     * @return array<string, mixed>
     */
    public static function inspect(array $setup, string $type, string $plugin = ''): array
    {
        if (($setup['tt_content'] ?? null) !== 'CASE' || ($setup['tt_content.']['key.']['field'] ?? null) !== 'CType') {
            return ['configured' => null, 'definition' => 'custom-selection-not-assessed'];
        }
        if (isset($setup['tt_content.'][$type]) && $setup['tt_content.'][$type] !== '') {
            $branch = $setup['tt_content.'][$type . '.'] ?? [];
            if ($setup['tt_content.'][$type] === 'CASE' && ($branch['key.']['field'] ?? null) === 'list_type'
                && !isset($branch[$plugin]) && !isset($branch['default'])
            ) {
                return ['configured' => false, 'definition' => 'missing-plugin-renderer'];
            }
            return ['configured' => true, 'definition' => 'explicit-type'];
        }
        $fallback = $setup['tt_content.']['default.'] ?? [];
        if (!isset($setup['tt_content.']['default'])
            || ($setup['tt_content.']['default'] === 'TEXT' && ($fallback['field'] ?? null) === 'CType'
                && ($fallback['htmlSpecialChars'] ?? null) === '1'
                && str_contains((string)($fallback['wrap'] ?? ''), 'has no rendering definition!'))
        ) {
            return ['configured' => false, 'definition' => 'missing-type-renderer'];
        }
        return ['configured' => null, 'definition' => 'custom-default-not-assessed'];
    }
}
