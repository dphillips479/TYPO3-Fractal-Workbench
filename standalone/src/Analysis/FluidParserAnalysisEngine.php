<?php

declare(strict_types=1);

namespace Typo3Fractal\Analysis;

use Composer\InstalledVersions;
use InvalidArgumentException;
use Throwable;
use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Diagnostic\DiagnosticLocation;
use Typo3Fractal\Diagnostic\DiagnosticSeverity;
use Typo3Fractal\Diagnostic\ComponentSupportState;
use TYPO3Fluid\Fluid\Core\Parser\SyntaxTree\EscapingNode;
use TYPO3Fluid\Fluid\Core\Parser\SyntaxTree\NodeInterface;
use TYPO3Fluid\Fluid\Core\Parser\SyntaxTree\ViewHelperNode;
use TYPO3Fluid\Fluid\Core\Rendering\RenderingContext;

/**
 * Version-gated bridge around the dual-major callable parser/tree interface. Fluid internal types never escape this class.
 *
 * @internal
 */
final class FluidParserAnalysisEngine implements ParserAnalysisEngineInterface
{
    private const MAX_NODES = 10_000;
    private const MAX_DEPTH = 100;

    /** @var array<string,string> */
    private readonly array $helperNamespaces;

    /** @param array<string,string> $helperNamespaces configured helper aliases, never component libraries */
    public function __construct(array $helperNamespaces = [])
    {
        foreach ($helperNamespaces as $alias => $namespace) {
            if (!is_string($alias) || preg_match('/^[a-z][a-z0-9]*$/D', $alias) !== 1
                || !is_string($namespace) || preg_match('/^[A-Za-z_][A-Za-z0-9_]*(?:\\\\[A-Za-z_][A-Za-z0-9_]*)*$/D', $namespace) !== 1
            ) {
                throw new InvalidArgumentException('Analysis helper namespaces must map stable Fluid aliases to PHP namespace prefixes.');
            }
        }
        ksort($helperNamespaces, SORT_STRING);
        $this->helperNamespaces = $helperNamespaces;
    }

    public function isAvailable(): bool
    {
        return in_array($this->fluidMajor(), [4, 5], true)
            && class_exists(RenderingContext::class)
            && class_exists(ViewHelperNode::class)
            && method_exists(RenderingContext::class, 'getTemplateParser');
    }

    public function cacheIdentity(): string
    {
        return 'fluid-parser-v2-major-' . ($this->fluidMajor() ?? 'unavailable')
            . '-helpers-' . hash('sha256', json_encode($this->helperNamespaces, JSON_THROW_ON_ERROR));
    }

    public function analyzeSource(
        string $source,
        string $relativeSource,
        array $componentAliases,
        string $cacheKey,
    ): ComponentContractAnalysis {
        $resolver = new AnalyzerViewHelperResolver();
        $resolver->addNamespace('f', 'TYPO3Fluid\\Fluid\\ViewHelpers');
        $knownAliases = array_values(array_unique([...array_keys($componentAliases), ...array_keys($this->helperNamespaces)]));
        foreach ($knownAliases as $alias) {
            $resolver->addNamespace($alias, 'Typo3Fractal\\Analysis\\Inert');
        }
        $context = new RenderingContext();
        $context->setViewHelperResolver($resolver);
        $index = new LexicalSourceIndex($source, $relativeSource);

        try {
            $state = $context->getTemplateParser()->parse($source, 'analysis:' . $relativeSource);
            $occurrences = $this->treeOccurrences($state->getRootNode(), $index, $relativeSource);
        } catch (Throwable $exception) {
            $unresolvedAliases = $index->unresolvedAliases($knownAliases);
            if ($unresolvedAliases !== [] && !$exception instanceof AnalysisLimitException) {
                return new ComponentContractAnalysis(
                    $relativeSource,
                    AnalysisFidelity::PARSER,
                    $cacheKey,
                    array_keys($componentAliases),
                    $index->namespaces(),
                    [],
                    [],
                    [],
                    [new Diagnostic(
                        'analysis.unresolved_alias',
                        DiagnosticSeverity::WARNING,
                        'analysis',
                        sprintf('Fluid alias "%s" is neither configured nor declared.', $unresolvedAliases[0]),
                        location: new DiagnosticLocation($relativeSource),
                        detail: 'Renderer candidates: standalone and typo3.native. Applicable configuration: libraries.<id>.alias/namespaces or TYPO3 Configuration/Fluid/Namespaces.php. Actual readiness is reported by adapter resolution.',
                        remediation: 'Configure the alias for Standalone, or select a TYPO3-native adapter that provides the registered namespace.',
                        supportState: ComponentSupportState::NOT_RENDERABLE_STANDALONE,
                    )],
                    $exception,
                );
            }
            $location = $this->exceptionLocation($exception, $relativeSource);
            $code = $exception instanceof AnalysisLimitException
                ? 'analysis.bounds_exceeded'
                : 'analysis.malformed';
            $message = $exception instanceof AnalysisLimitException
                ? 'Fluid analysis exceeded its structural safety limits.'
                : 'The Fluid template is malformed and could not be analyzed.';

            return new ComponentContractAnalysis(
                $relativeSource,
                AnalysisFidelity::PARSER,
                $cacheKey,
                array_keys($componentAliases),
                [],
                [],
                [],
                [],
                [new Diagnostic(
                    $code,
                    DiagnosticSeverity::ERROR,
                    'analysis',
                    $message,
                    location: $location,
                    remediation: $exception instanceof AnalysisLimitException
                        ? 'Reduce template nesting or split the template into smaller components.'
                        : 'Correct the Fluid syntax at the reported source location.',
                )],
                $exception,
            );
        }

        $diagnostics = [];
        foreach ($index->unresolvedAliases($knownAliases) as $alias) {
            $diagnostics[] = new Diagnostic(
                'analysis.unresolved_alias',
                DiagnosticSeverity::WARNING,
                'analysis',
                sprintf('Fluid alias "%s" is neither configured nor declared.', $alias),
                location: new DiagnosticLocation($relativeSource),
                detail: 'Renderer candidates: standalone and typo3.native. Applicable configuration: libraries.<id>.alias/namespaces or TYPO3 Configuration/Fluid/Namespaces.php. Actual readiness is reported by adapter resolution.',
                remediation: 'Configure the alias for Standalone, or select a TYPO3-native adapter that provides the registered namespace.',
                supportState: ComponentSupportState::NOT_RENDERABLE_STANDALONE,
            );
        }

        return AnalysisResultFactory::build(
            $relativeSource,
            AnalysisFidelity::PARSER,
            $cacheKey,
            $occurrences,
            $index->namespaces(),
            $componentAliases,
            $diagnostics,
        );
    }

    /** @return list<SourceOccurrence> */
    private function treeOccurrences(
        NodeInterface $root,
        LexicalSourceIndex $index,
        string $relativeSource,
    ): array {
        $occurrences = [];
        $visited = 0;
        $visit = function (NodeInterface $node, int $depth) use (&$visit, &$occurrences, &$visited, $index, $relativeSource): void {
            if (++$visited > self::MAX_NODES || $depth > self::MAX_DEPTH) {
                throw new AnalysisLimitException('Fluid analysis tree limit exceeded.');
            }
            if ($node instanceof EscapingNode) {
                $visit($node->getNode(), $depth + 1);

                return;
            }
            if ($node instanceof ViewHelperNode) {
                $identity = strtolower($node->getNamespace()) . ':' . $node->getName();
                $occurrence = $index->next($identity);
                if ($occurrence instanceof SourceOccurrence) {
                    $occurrences[] = $occurrence;
                }
            }
            foreach ($node->getChildNodes() as $childNode) {
                $visit($childNode, $depth + 1);
            }
            if ($node instanceof ViewHelperNode) {
                foreach ($node->getArguments() as $argumentNode) {
                    if ($argumentNode instanceof NodeInterface) {
                        $visit($argumentNode, $depth + 1);
                    }
                }
            }
        };
        $visit($root, 0);

        return $occurrences;
    }

    private function exceptionLocation(Throwable $exception, string $relativeSource): DiagnosticLocation
    {
        if (preg_match('/line\s+([1-9][0-9]*)\s+at character\s+([1-9][0-9]*)/i', $exception->getMessage(), $matches) === 1) {
            return new DiagnosticLocation($relativeSource, (int)$matches[1], (int)$matches[2]);
        }

        return new DiagnosticLocation($relativeSource);
    }

    private function fluidMajor(): ?int
    {
        if (!class_exists(InstalledVersions::class) || !InstalledVersions::isInstalled('typo3fluid/fluid')) {
            return null;
        }
        $version = InstalledVersions::getVersion('typo3fluid/fluid')
            ?? InstalledVersions::getPrettyVersion('typo3fluid/fluid');
        if (!is_string($version) || preg_match('/^(?:v)?([0-9]+)/', $version, $matches) !== 1) {
            return null;
        }

        return (int)$matches[1];
    }
}
