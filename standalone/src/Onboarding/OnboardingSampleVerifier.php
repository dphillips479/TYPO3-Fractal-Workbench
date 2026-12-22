<?php

declare(strict_types=1);

namespace Typo3Fractal\Onboarding;

use Throwable;
use Typo3Fractal\Preview\ComponentPreviewRenderer;
use Typo3Fractal\Preview\ComponentPreviewRequest;
use Typo3Fractal\Renderer\RenderDiagnostic;

final readonly class OnboardingSampleVerifier
{
    public function verify(OnboardingProposal $proposal, ComponentPreviewRenderer $renderer): OnboardingVerification
    {
        if ($renderer->backendId() !== $proposal->rendererId) {
            return new OnboardingVerification(
                'error',
                $renderer->backendId(),
                'The active renderer does not match the renderer selected for this proposal.',
                'Select the active renderer, inspect the regenerated proposal, and confirm it again.',
            );
        }
        $available = array_column($renderer->components(), 'identifier');
        if (!in_array($proposal->componentIdentifier, $available, true)) {
            return new OnboardingVerification(
                'not-present',
                $renderer->backendId(),
                'The generated sample has not been discovered in this library yet.',
                'Confirm the exact proposal through a trusted local host, then reload discovery.',
            );
        }

        try {
            $response = $renderer->render(new ComponentPreviewRequest(
                $proposal->componentIdentifier,
                ['label' => 'Fractal onboarding verification'],
            ));
        } catch (Throwable) {
            return new OnboardingVerification(
                'error',
                $renderer->backendId(),
                'The selected renderer could not render the generated sample.',
                'Run validation for the selected library and correct the reported component error.',
            );
        }
        $hasErrors = false;
        foreach ($response->renderResult->diagnostics as $diagnostic) {
            if ($diagnostic->severity === RenderDiagnostic::SEVERITY_ERROR) {
                $hasErrors = true;
                break;
            }
        }
        if ($response->backendId !== $proposal->rendererId
            || $hasErrors
            || !str_contains($response->html, 'data-t3f-onboarding-sample="verified"')
            || !str_contains($response->html, 'Fractal onboarding verification')
        ) {
            return new OnboardingVerification(
                'error',
                $renderer->backendId(),
                'The selected renderer returned an incomplete onboarding sample.',
                'Inspect the renderer diagnostics; do not treat this sample as verified.',
            );
        }

        return new OnboardingVerification(
            'verified',
            $renderer->backendId(),
            'The generated sample rendered successfully in the selected renderer.',
        );
    }
}
