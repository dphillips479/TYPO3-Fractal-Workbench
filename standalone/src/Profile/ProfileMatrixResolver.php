<?php

declare(strict_types=1);

namespace Typo3Fractal\Profile;

use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Diagnostic\DiagnosticSeverity;
use Typo3Fractal\Scenario\Scenario;
use Typo3Fractal\Validation\ContractViolation;
use Typo3Fractal\Validation\ContractViolationException;
use Typo3Fractal\Validation\JsonPointer;
use Typo3Fractal\Validation\ViolationCode;

final class ProfileMatrixResolver
{
    public function resolve(
        Scenario $scenario,
        ProfileCatalog $catalog,
        ProfileCapabilitySet $capabilities = new ProfileCapabilitySet(),
    ): ProfileMatrixResult {
        $entries = [];
        foreach ($catalog->combinations() as $combinationIndex => $combination) {
            $intent = [];
            $overrides = [];
            foreach ($combination->profiles as $profileIndex => $profileId) {
                $profile = $catalog->profile($profileId);
                foreach ($profile->dimensions() as $dimension => $value) {
                    if (array_key_exists($dimension, $intent) && $intent[$dimension] !== $value) {
                        $this->fail(
                            JsonPointer::append(JsonPointer::append(JsonPointer::append('/combinations', $combinationIndex), 'profiles'), $profileIndex),
                            sprintf('Profile combination "%s" defines conflicting "%s" values.', $combination->id, $dimension),
                        );
                    }
                    $intent[$dimension] = $value;
                }
                foreach ($profile->arguments as $name => $value) {
                    if (array_key_exists($name, $overrides) && $overrides[$name] !== $value) {
                        $this->fail(
                            JsonPointer::append(JsonPointer::append('/combinations', $combinationIndex), 'profiles'),
                            sprintf('Profile combination "%s" defines conflicting argument "%s" values.', $combination->id, $name),
                        );
                    }
                    $overrides[$name] = $value;
                }
            }
            ksort($intent, SORT_STRING);
            ksort($overrides, SORT_STRING);
            $applied = [];
            $diagnostics = [];
            foreach (ProfileDimension::all() as $dimension) {
                if (!array_key_exists($dimension, $intent)) {
                    continue;
                }
                $capability = ProfileDimension::capability($dimension, $intent[$dimension]);
                if ($capability === null || $capabilities->has($capability)) {
                    $applied[$dimension] = $intent[$dimension];
                    continue;
                }
                $diagnostics[] = new Diagnostic(
                    code: 'profile.unsupported_dimension',
                    severity: DiagnosticSeverity::WARNING,
                    scope: 'profile.' . strtolower($dimension),
                    message: sprintf('Profile dimension "%s" is requested but not applied.', $dimension),
                    detail: sprintf('Required capability: %s.', $capability),
                    remediation: $capability === ProfileCapabilitySet::PSEUDO_STATE
                        ? 'Use a browser adapter that explicitly supports pseudo-state forcing; core records intent only.'
                        : sprintf('Use an integration that declares capability "%s" or omit this dimension.', $capability),
                );
            }
            ksort($applied, SORT_STRING);
            $arguments = array_replace($scenario->arguments(), $overrides);
            ksort($arguments, SORT_STRING);
            $entries[] = new ResolvedProfileEntry(
                id: $combination->id,
                label: $combination->label,
                scenarioId: $scenario->id,
                arguments: $arguments,
                intent: $intent,
                applied: $applied,
                diagnostics: $diagnostics,
            );
        }

        return new ProfileMatrixResult($scenario->id, $capabilities, $entries);
    }

    private function fail(string $path, string $message): never
    {
        throw new ContractViolationException([
            new ContractViolation(ViolationCode::INVALID_ARGUMENT_VALUE, $path, $message),
        ]);
    }
}
