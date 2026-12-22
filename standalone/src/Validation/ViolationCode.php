<?php

declare(strict_types=1);

namespace Typo3Fractal\Validation;

final class ViolationCode
{
    public const UNSUPPORTED_SCHEMA_VERSION = 'unsupported_schema_version';
    public const UNKNOWN_FIELD = 'unknown_field';
    public const COMPONENT_MISMATCH = 'component_mismatch';
    public const DUPLICATE_SCENARIO_ID = 'duplicate_scenario_id';
    public const INVALID_SCENARIO_ID = 'invalid_scenario_id';
    public const INVALID_LABEL = 'invalid_label';
    public const UNKNOWN_ARGUMENT = 'unknown_argument';
    public const INVALID_ARGUMENT_VALUE = 'invalid_argument_value';
    public const UNKNOWN_SLOT = 'unknown_slot';
    public const UNKNOWN_NODE_TYPE = 'unknown_node_type';
    public const TEXT_NOT_ALLOWED = 'text_not_allowed';
    public const COMPONENT_NOT_ALLOWED = 'component_not_allowed';
    public const UNKNOWN_COMPONENT = 'unknown_component';
    public const CYCLE_DETECTED = 'cycle_detected';
    public const MAX_DEPTH_EXCEEDED = 'max_depth_exceeded';
    public const MAX_NODES_EXCEEDED = 'max_nodes_exceeded';
    public const MAX_TEXT_LENGTH_EXCEEDED = 'max_text_length_exceeded';
    public const MAX_SCENARIOS_EXCEEDED = 'max_scenarios_exceeded';
    public const FILE_TOO_LARGE = 'file_too_large';
    public const INVALID_POLICY = 'invalid_policy';
    public const UNRESOLVED_POLICY_REFERENCE = 'unresolved_policy_reference';

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [
            self::UNSUPPORTED_SCHEMA_VERSION,
            self::UNKNOWN_FIELD,
            self::COMPONENT_MISMATCH,
            self::DUPLICATE_SCENARIO_ID,
            self::INVALID_SCENARIO_ID,
            self::INVALID_LABEL,
            self::UNKNOWN_ARGUMENT,
            self::INVALID_ARGUMENT_VALUE,
            self::UNKNOWN_SLOT,
            self::UNKNOWN_NODE_TYPE,
            self::TEXT_NOT_ALLOWED,
            self::COMPONENT_NOT_ALLOWED,
            self::UNKNOWN_COMPONENT,
            self::CYCLE_DETECTED,
            self::MAX_DEPTH_EXCEEDED,
            self::MAX_NODES_EXCEEDED,
            self::MAX_TEXT_LENGTH_EXCEEDED,
            self::MAX_SCENARIOS_EXCEEDED,
            self::FILE_TOO_LARGE,
            self::INVALID_POLICY,
            self::UNRESOLVED_POLICY_REFERENCE,
        ];
    }

    private function __construct() {}
}
