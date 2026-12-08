<?php

/**
 * Copyright 2024-2026 Wingify Software Pvt. Ltd.
 *
 * Licensed under the Apache License, Version 2.0 (the "License");
 * you may not use this file except in compliance with the License.
 * You may obtain a copy of the License at
 *
 *    http://www.apache.org/licenses/LICENSE-2.0
 *
 * Unless required by applicable law or agreed to in writing, software
 * distributed under the License is distributed on an "AS IS" BASIS,
 * WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
 * See the License for the specific language governing permissions and
 * limitations under the License.
 */

declare(strict_types=1);

namespace WingifyOpenFeatureProvider;

use InvalidArgumentException;
use OpenFeature\implementation\common\Metadata;
use OpenFeature\interfaces\provider\Reason;
use OpenFeature\implementation\provider\ResolutionDetailsBuilder;
use OpenFeature\implementation\provider\ResolutionError;
use OpenFeature\interfaces\common\LoggerAwareTrait;
use OpenFeature\interfaces\common\Metadata as IMetadata;
use OpenFeature\interfaces\flags\EvaluationContext;
use OpenFeature\interfaces\hooks\Hook;
use OpenFeature\interfaces\provider\ErrorCode;
use OpenFeature\interfaces\provider\Provider;
use OpenFeature\interfaces\provider\ResolutionDetails;
use wingify\Utils\GetFlagResultUtil;
use wingify\WingifyClient;
use WingifyOpenFeatureProvider\Constants\ProviderConstants;
use WingifyOpenFeatureProvider\Utils\FlagMetadataUtil;

/**
 * OpenFeature provider that evaluates flags through an initialized Wingify FME client.
 */
class WingifyProvider implements Provider
{
    use LoggerAwareTrait;

    /** @var Hook[] */
    private array $hooks = [];

    private WingifyClient $client;

    /**
     * Creates a provider backed by an initialized Wingify client.
     *
     * @param WingifyClient $wingifyClient Initialized client from {@see \wingify\Wingify::init()}
     *
     * @return void
     *
     * @throws InvalidArgumentException When the client does not expose getFlag()
     * @throws \TypeError When the argument is not a WingifyClient instance
     */
    public function __construct(object $wingifyClient)
    {
        if (!method_exists($wingifyClient, 'getFlag')) {
            throw new InvalidArgumentException(
                'WingifyProvider requires an initialized Wingify client with getFlag()'
            );
        }

        if (!$wingifyClient instanceof WingifyClient) {
            throw new \TypeError(sprintf(
                '%s::__construct(): Argument #1 ($wingifyClient) must be of type %s, %s given',
                self::class,
                WingifyClient::class,
                get_debug_type($wingifyClient)
            ));
        }

        $this->client = $wingifyClient;
    }

    /**
     * Returns OpenFeature metadata for this provider.
     *
     * @return IMetadata Provider metadata including the provider name
     */
    public function getMetadata(): IMetadata
    {
        return new Metadata(ProviderConstants::PROVIDER_NAME);
    }

    /**
     * Returns registered OpenFeature hooks for this provider.
     *
     * @return Hook[] Registered hooks for this provider
     */
    public function getHooks(): array
    {
        return $this->hooks;
    }

    /**
     * Resolves a boolean flag value.
     *
     * Without a variable `key`, returns whether the feature is enabled. With a `key`,
     * returns that boolean variable, or the default when the type does not match.
     *
     * @param string $flagKey Feature flag key
     * @param bool $defaultValue Fallback when evaluation fails or the variable is invalid
     * @param EvaluationContext|null $context Evaluation context with user id and optional variable `key`
     *
     * @return ResolutionDetails Resolved boolean value, reason, and optional metadata/error
     */
    public function resolveBooleanValue(
        string $flagKey,
        bool $defaultValue,
        ?EvaluationContext $context = null
    ): ResolutionDetails {
        $validationMessage = $this->validateResolveInputs(
            $flagKey,
            $defaultValue,
            $context,
            ProviderConstants::DEFAULT_VALUE_TYPE_BOOL
        );
        if ($validationMessage !== null) {
            return $this->buildValidationFailureDetails(
                $defaultValue,
                $validationMessage['message'],
                $validationMessage['errorCode']
            );
        }

        try {
            $flag = $this->getFlagResult($flagKey, $context);
            $variableKey = $this->readVariableKey($context);

            if ($variableKey === null) {
                $enabled = $flag->isEnabled();

                return $this->buildResolutionDetails(
                    $enabled,
                    $flag,
                    null,
                    $enabled ? Reason::TARGETING_MATCH : Reason::DISABLED
                );
            }

            $variables = $flag->getVariables();
            if (!is_array($variables) || !array_key_exists($variableKey, $variables)) {
                return $this->buildResolutionDetails($defaultValue, $flag, null, Reason::DEFAULT);
            }

            $value = $variables[$variableKey];
            if (!is_bool($value)) {
                return $this->buildResolutionDetails($defaultValue, $flag, null, Reason::DEFAULT);
            }

            return $this->buildResolutionDetails($value, $flag);
        } catch (\Throwable $e) {
            return $this->buildResolutionDetails(
                $defaultValue,
                null,
                new ResolutionError(ErrorCode::GENERAL(), $e->getMessage()),
                Reason::ERROR
            );
        }
    }

    /**
     * Resolves a string flag variable.
     *
     * Requires attribute `key` for the Wingify variable name; otherwise returns the default.
     *
     * @param string $flagKey Feature flag key
     * @param string $defaultValue Fallback when evaluation fails or the variable is invalid
     * @param EvaluationContext|null $context Evaluation context with user id and optional variable `key`
     *
     * @return ResolutionDetails Resolved string value, reason, and optional metadata/error
     */
    public function resolveStringValue(
        string $flagKey,
        string $defaultValue,
        ?EvaluationContext $context = null
    ): ResolutionDetails {
        $validationMessage = $this->validateResolveInputs(
            $flagKey,
            $defaultValue,
            $context,
            ProviderConstants::DEFAULT_VALUE_TYPE_STRING
        );
        if ($validationMessage !== null) {
            return $this->buildValidationFailureDetails(
                $defaultValue,
                $validationMessage['message'],
                $validationMessage['errorCode']
            );
        }

        return $this->resolveScalarValue(
            $flagKey,
            $defaultValue,
            $context,
            ProviderConstants::DEFAULT_VALUE_TYPE_STRING,
            'is_string'
        );
    }

    /**
     * Resolves an integer flag variable.
     *
     * Requires attribute `key` for the Wingify variable name; otherwise returns the default.
     *
     * @param string $flagKey Feature flag key
     * @param int $defaultValue Fallback when evaluation fails or the variable is invalid
     * @param EvaluationContext|null $context Evaluation context with user id and optional variable `key`
     *
     * @return ResolutionDetails Resolved integer value, reason, and optional metadata/error
     */
    public function resolveIntegerValue(
        string $flagKey,
        int $defaultValue,
        ?EvaluationContext $context = null
    ): ResolutionDetails {
        $validationMessage = $this->validateResolveInputs(
            $flagKey,
            $defaultValue,
            $context,
            ProviderConstants::DEFAULT_VALUE_TYPE_INT
        );
        if ($validationMessage !== null) {
            return $this->buildValidationFailureDetails(
                $defaultValue,
                $validationMessage['message'],
                $validationMessage['errorCode']
            );
        }

        return $this->resolveScalarValue(
            $flagKey,
            $defaultValue,
            $context,
            ProviderConstants::DEFAULT_VALUE_TYPE_INT,
            'is_int'
        );
    }

    /**
     * Resolves a float flag variable.
     *
     * Integers from the SDK are coerced to float. Requires attribute `key`; otherwise returns the default.
     *
     * @param string $flagKey Feature flag key
     * @param float $defaultValue Fallback when evaluation fails or the variable is invalid
     * @param EvaluationContext|null $context Evaluation context with user id and optional variable `key`
     *
     * @return ResolutionDetails Resolved float value, reason, and optional metadata/error
     */
    public function resolveFloatValue(
        string $flagKey,
        float $defaultValue,
        ?EvaluationContext $context = null
    ): ResolutionDetails {
        $validationMessage = $this->validateResolveInputs(
            $flagKey,
            $defaultValue,
            $context,
            ProviderConstants::DEFAULT_VALUE_TYPE_FLOAT
        );
        if ($validationMessage !== null) {
            return $this->buildValidationFailureDetails(
                $defaultValue,
                $validationMessage['message'],
                $validationMessage['errorCode']
            );
        }

        return $this->resolveScalarValue(
            $flagKey,
            $defaultValue,
            $context,
            ProviderConstants::DEFAULT_VALUE_TYPE_FLOAT,
            static function ($value): bool {
                return is_float($value) || is_int($value);
            },
            static function ($value) {
                return is_int($value) ? (float) $value : $value;
            }
        );
    }

    /**
     * Resolves an object/JSON flag value.
     *
     * With attribute `key`, returns that JSON variable when it is an array/object; otherwise the default.
     * Without `key`, returns all flag variables (including an empty map).
     *
     * @param string $flagKey Feature flag key
     * @param mixed $defaultValue Fallback when evaluation fails or the variable is invalid
     * @param EvaluationContext|null $context Evaluation context with user id and optional variable `key`
     *
     * @return ResolutionDetails Resolved object value, reason, and optional metadata/error
     */
    public function resolveObjectValue(
        string $flagKey,
        $defaultValue,
        ?EvaluationContext $context = null
    ): ResolutionDetails {
        $validationMessage = $this->validateResolveInputs(
            $flagKey,
            $defaultValue,
            $context,
            ProviderConstants::DEFAULT_VALUE_TYPE_OBJECT
        );
        if ($validationMessage !== null) {
            return $this->buildValidationFailureDetails(
                $defaultValue,
                $validationMessage['message'],
                $validationMessage['errorCode']
            );
        }

        try {
            $flag = $this->getFlagResult($flagKey, $context);
            $variables = $flag->getVariables();
            $variableKey = $this->readVariableKey($context);

            if ($variableKey !== null) {
                // Missing key or non-object/JSON type → default.
                if (
                    array_key_exists($variableKey, $variables)
                    && (is_array($variables[$variableKey]) || is_object($variables[$variableKey]))
                ) {
                    return $this->buildResolutionDetails($variables[$variableKey], $flag);
                }

                return $this->buildResolutionDetails($defaultValue, $flag, null, Reason::DEFAULT);
            }

            // No variable key → return all variables (including an empty map).
            return $this->buildResolutionDetails(
                is_array($variables) ? $variables : $defaultValue,
                $flag
            );
        } catch (\Throwable $e) {
            return $this->buildResolutionDetails(
                $defaultValue,
                null,
                new ResolutionError(ErrorCode::GENERAL(), $e->getMessage()),
                Reason::ERROR
            );
        }
    }

    /**
     * Returns the underlying Wingify client used for evaluation.
     *
     * @return WingifyClient Initialized Wingify client backing this provider
     */
    public function getClient(): WingifyClient
    {
        return $this->client;
    }

    /**
     * Resolves a typed scalar variable via Wingify getFlag().
     *
     * @template TValue
     * @param string $flagKey Feature flag key
     * @param TValue $defaultValue Fallback when evaluation fails or the variable is invalid
     * @param EvaluationContext|null $context Evaluation context with user id and optional variable `key`
     * @param string $defaultValueType Expected OpenFeature default-value type label
     * @param callable|string $typeChecker Callable or built-in type check function name
     * @param callable(mixed): mixed|null $valueNormalizer Optional normalizer applied after a type match
     *
     * @return ResolutionDetails Resolved scalar value, reason, and optional metadata/error
     */
    private function resolveScalarValue(
        string $flagKey,
        $defaultValue,
        ?EvaluationContext $context,
        string $defaultValueType,
        $typeChecker,
        ?callable $valueNormalizer = null
    ): ResolutionDetails {
        try {
            $flag = $this->getFlagResult($flagKey, $context);
            $variableKey = $this->readVariableKey($context);

            if ($variableKey === null) {
                return $this->buildResolutionDetails($defaultValue, $flag, null, Reason::DEFAULT);
            }

            $variables = $flag->getVariables();
            if (!is_array($variables) || !array_key_exists($variableKey, $variables)) {
                return $this->buildResolutionDetails($defaultValue, $flag, null, Reason::DEFAULT);
            }

            $value = $variables[$variableKey];

            $matchesType = is_string($typeChecker)
                ? $typeChecker($value)
                : (bool) $typeChecker($value);

            if (!$matchesType) {
                return $this->buildResolutionDetails($defaultValue, $flag, null, Reason::DEFAULT);
            }

            if ($valueNormalizer !== null) {
                $value = $valueNormalizer($value);
            }

            return $this->buildResolutionDetails($value, $flag);
        } catch (\Throwable $e) {
            return $this->buildResolutionDetails(
                $defaultValue,
                null,
                new ResolutionError(ErrorCode::GENERAL(), $e->getMessage()),
                Reason::ERROR
            );
        }
    }

    /**
     * Evaluates a feature flag through the Wingify SDK.
     *
     * @param string $flagKey Feature flag key
     * @param EvaluationContext $context Validated evaluation context with a usable user id
     *
     * @return GetFlagResultUtil Wingify flag evaluation result
     */
    private function getFlagResult(string $flagKey, EvaluationContext $context): GetFlagResultUtil
    {
        $wingifyContext = $this->convertToWingifyContext($context);

        return $this->client->getFlag($flagKey, $wingifyContext);
    }

    /**
     * Validates flag key, default value type, and evaluation context for a resolve call.
     *
     * @param mixed $flagKey Feature flag key to validate
     * @param mixed $defaultValue Default value to type-check
     * @param EvaluationContext|null $context Evaluation context to validate
     * @param string $defaultValueType Expected OpenFeature default-value type label
     *
     * @return array{message: string, errorCode: ErrorCode}|null Validation error payload, or null when valid
     */
    private function validateResolveInputs(
        $flagKey,
        $defaultValue,
        ?EvaluationContext $context,
        string $defaultValueType
    ): ?array {
        $flagKeyError = $this->validateFlagKey($flagKey);
        if ($flagKeyError !== null) {
            return $flagKeyError;
        }

        $defaultValueError = $this->validateDefaultValue($defaultValue, $defaultValueType);
        if ($defaultValueError !== null) {
            return $defaultValueError;
        }

        return $this->validateEvaluationContext($context);
    }

    /**
     * Ensures the flag key is a non-empty string.
     *
     * @param mixed $flagKey Feature flag key to validate
     *
     * @return array{message: string, errorCode: ErrorCode}|null Validation error payload, or null when valid
     */
    private function validateFlagKey($flagKey): ?array
    {
        if (!is_string($flagKey)) {
            return $this->validationError('flagKey must be a string', ErrorCode::GENERAL());
        }

        if (trim($flagKey) === '') {
            return $this->validationError('flagKey must not be empty', ErrorCode::GENERAL());
        }

        return null;
    }

    /**
     * Ensures the default value matches the expected OpenFeature type.
     *
     * @param mixed $defaultValue Default value to type-check
     * @param string $expectedType Expected OpenFeature default-value type label
     *
     * @return array{message: string, errorCode: ErrorCode}|null Validation error payload, or null when valid
     */
    private function validateDefaultValue($defaultValue, string $expectedType): ?array
    {
        $isValid = match ($expectedType) {
            ProviderConstants::DEFAULT_VALUE_TYPE_BOOL => is_bool($defaultValue),
            ProviderConstants::DEFAULT_VALUE_TYPE_STRING => is_string($defaultValue),
            ProviderConstants::DEFAULT_VALUE_TYPE_INT => is_int($defaultValue),
            ProviderConstants::DEFAULT_VALUE_TYPE_FLOAT => is_float($defaultValue),
            ProviderConstants::DEFAULT_VALUE_TYPE_OBJECT => is_object($defaultValue) || is_array($defaultValue),
            default => false,
        };

        if (!$isValid) {
            return $this->validationError(
                sprintf('defaultValue must be of type %s', $expectedType),
                ErrorCode::TYPE_MISMATCH()
            );
        }

        return null;
    }

    /**
     * Ensures context is present and includes a usable user id.
     *
     * @param EvaluationContext|null $context Evaluation context to validate
     *
     * @return array{message: string, errorCode: ErrorCode}|null Validation error payload, or null when valid
     */
    private function validateEvaluationContext(?EvaluationContext $context): ?array
    {
        if ($context === null) {
            return $this->validationError('context is required', ErrorCode::INVALID_CONTEXT());
        }

        // targetingKey, attribute `id`, or `user.id` are all accepted.
        if ($this->resolveUserId($context) !== null) {
            return null;
        }

        // Missing user id → default; keep prior targetingKey error messages.
        $targetingKey = $context->getTargetingKey();
        if (!is_string($targetingKey)) {
            return $this->validationError(
                'context targetingKey must be a string',
                ErrorCode::TARGETING_KEY_MISSING()
            );
        }

        return $this->validationError(
            'context targetingKey must not be empty',
            ErrorCode::TARGETING_KEY_MISSING()
        );
    }

    /**
     * Resolves Wingify user id from targetingKey, attribute `id`, or nested `user.id`.
     *
     * @param EvaluationContext $context Evaluation context that may contain a user id
     *
     * @return string|null Non-empty user id, or null when none is available
     */
    private function resolveUserId(EvaluationContext $context): ?string
    {
        $targetingKey = $context->getTargetingKey();
        if (is_string($targetingKey) && trim($targetingKey) !== '') {
            return $targetingKey;
        }

        $attributes = $context->getAttributes();
        $normalized = $this->normalizeUserId($attributes->get(ProviderConstants::ID_FIELD));
        if ($normalized !== null) {
            return $normalized;
        }

        $user = $attributes->get(ProviderConstants::USER_FIELD);
        if (is_array($user)) {
            return $this->normalizeUserId($user[ProviderConstants::ID_FIELD] ?? null);
        }

        return null;
    }

    /**
     * Normalizes a raw user id attribute to a non-empty string.
     *
     * @param mixed $value Raw user id from targeting attributes
     *
     * @return string|null Non-empty user id, or null when blank/invalid
     */
    private function normalizeUserId($value): ?string
    {
        if (is_string($value) && trim($value) !== '') {
            return $value;
        }

        if (is_int($value)) {
            return (string) $value;
        }

        return null;
    }

    /**
     * Builds a validation error payload for resolve helpers.
     *
     * @param string $message Human-readable validation failure message
     * @param ErrorCode $errorCode OpenFeature error code for the failure
     *
     * @return array{message: string, errorCode: ErrorCode} Validation error payload
     */
    private function validationError(string $message, ErrorCode $errorCode): array
    {
        return [
            'message' => $message,
            'errorCode' => $errorCode,
        ];
    }

    /**
     * Builds resolution details for an input validation failure.
     *
     * @param mixed $defaultValue Fallback value returned to the caller
     * @param string $message Human-readable validation failure message
     * @param ErrorCode $errorCode OpenFeature error code for the failure
     *
     * @return ResolutionDetails Default value with ERROR reason and validation metadata
     */
    private function buildValidationFailureDetails(
        $defaultValue,
        string $message,
        ErrorCode $errorCode
    ): ResolutionDetails {
        $this->logValidationError($message);

        return $this->buildResolutionDetails(
            $defaultValue,
            null,
            new ResolutionError($errorCode, $message),
            Reason::ERROR,
            FlagMetadataUtil::withValidationError($message)
        );
    }

    /**
     * Logs a validation error to the PSR logger and PHP error_log.
     *
     * @param string $message Human-readable validation failure message
     *
     * @return void
     */
    private function logValidationError(string $message): void
    {
        $prefixed = sprintf('[%s] %s', ProviderConstants::PROVIDER_NAME, $message);
        $this->getLogger()->error($prefixed);
        error_log($prefixed);
    }

    /**
     * Reads the Wingify variable name from evaluation context attribute `key`.
     *
     * @param EvaluationContext|null $context Evaluation context that may include attribute `key`
     *
     * @return string|null Non-empty variable key, or null when absent
     */
    private function readVariableKey(?EvaluationContext $context): ?string
    {
        if ($context === null) {
            return null;
        }

        $key = $context->getAttributes()->get(ProviderConstants::VARIABLE_KEY_FIELD);
        if (!is_string($key) || $key === '') {
            return null;
        }

        return $key;
    }

    /**
     * Maps OpenFeature evaluation context to the array shape Wingify {@see WingifyClient::getFlag()} expects.
     *
     * @param EvaluationContext $evaluationContext OpenFeature evaluation context
     *
     * @return array<string, mixed> Wingify getFlag() context payload
     */
    private function convertToWingifyContext(EvaluationContext $evaluationContext): array
    {
        $attributes = $evaluationContext->getAttributes();
        $wingifyContext = [];

        $id = $this->resolveUserId($evaluationContext);
        if ($id !== null) {
            $wingifyContext['id'] = $id;
        }

        foreach (ProviderConstants::WINGIFY_CONTEXT_FIELDS as $field) {
            $value = $attributes->get($field);
            if ($value !== null) {
                $wingifyContext[$field] = $value;
            }
        }

        if (!isset($wingifyContext['userAgent'])) {
            $wingifyContext['userAgent'] = $attributes->get('userAgent') ?? '';
        }

        if (!isset($wingifyContext['ipAddress'])) {
            $wingifyContext['ipAddress'] = $attributes->get('ipAddress') ?? '';
        }

        if (!isset($wingifyContext[ProviderConstants::CUSTOM_VARIABLES_FIELD])) {
            $customVariables = $attributes->get(ProviderConstants::CUSTOM_VARIABLES_FIELD);
            if ($customVariables === null) {
                $customVariables = $attributes->get(ProviderConstants::CUSTOM_ATTRIBUTES_FIELD);
            }

            if (is_array($customVariables)) {
                $wingifyContext[ProviderConstants::CUSTOM_VARIABLES_FIELD] = $customVariables;
            }
        }

        $user = $attributes->get(ProviderConstants::USER_FIELD);
        $customVariablesKey = ProviderConstants::CUSTOM_VARIABLES_FIELD;
        if (is_array($user) && isset($wingifyContext[$customVariablesKey]) && is_array($wingifyContext[$customVariablesKey])) {
            foreach ($user as $userField => $userValue) {
                if ($userField === ProviderConstants::ID_FIELD) {
                    continue;
                }
                if (!array_key_exists($userField, $wingifyContext[$customVariablesKey])) {
                    $wingifyContext[$customVariablesKey][$userField] = $userValue;
                }
            }
        } elseif (is_array($user)) {
            $merged = [];
            foreach ($user as $userField => $userValue) {
                if ($userField !== ProviderConstants::ID_FIELD) {
                    $merged[$userField] = $userValue;
                }
            }
            if ($merged !== []) {
                $wingifyContext[$customVariablesKey] = $merged;
            }
        }

        return $wingifyContext;
    }

    /**
     * Builds OpenFeature resolution details with value, optional error, reason, and metadata.
     *
     * Successful targeting hits default to {@see Reason::TARGETING_MATCH} when no reason is provided.
     * Callers should pass {@see Reason::DEFAULT} or {@see Reason::DISABLED} for fallback / off paths.
     *
     * @param mixed $value Resolved flag value
     * @param GetFlagResultUtil|null $flag Wingify flag result used for session metadata
     * @param ResolutionError|null $error Optional resolution error details
     * @param string|null $reason OpenFeature reason; defaults to TARGETING_MATCH when unset and no error
     * @param array<string, bool|int|float|string>|null $metadata Optional metadata when no flag result is present
     *
     * @return ResolutionDetails Built OpenFeature resolution details
     */
    private function buildResolutionDetails(
        $value,
        ?GetFlagResultUtil $flag = null,
        ?ResolutionError $error = null,
        ?string $reason = null,
        ?array $metadata = null
    ): ResolutionDetails {
        $resolutionDetails = new ResolutionDetailsBuilder();

        if (is_object($value) && $value instanceof \stdClass) {
            $value = (array) $value;
        }

        $resolutionDetails->withValue($value);

        if ($flag !== null) {
            $this->applyFlagMetadata($resolutionDetails, $flag);
        } elseif ($metadata !== null && $metadata !== []) {
            $resolutionDetails->withMetadata($metadata);
        }

        if ($error !== null) {
            $resolutionDetails->withError($error);
        }

        if ($reason !== null) {
            $resolutionDetails->withReason($reason);
        } elseif ($error === null) {
            $resolutionDetails->withReason(Reason::TARGETING_MATCH);
        }

        return $resolutionDetails->build();
    }

    /**
     * Attaches Wingify session metadata from a flag result onto resolution details.
     *
     * @param ResolutionDetailsBuilder $builder Resolution details builder to update
     * @param GetFlagResultUtil $flag Wingify flag result that may include session metadata
     *
     * @return void
     */
    private function applyFlagMetadata(ResolutionDetailsBuilder $builder, GetFlagResultUtil $flag): void
    {
        $metadata = FlagMetadataUtil::build($flag);
        if ($metadata === []) {
            return;
        }

        $builder->withMetadata($metadata);
    }
}
