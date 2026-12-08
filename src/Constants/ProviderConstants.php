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

namespace WingifyOpenFeatureProvider\Constants;

/**
 * Shared constants for the Wingify OpenFeature PHP provider.
 *
 * @see https://github.com/wingify/wingify-openfeature-provider-node/blob/master/src/constants.ts
 * @see https://github.com/wingify/wingify-openfeature-provider-python/blob/master/wingify_provider/constants.py
 */
final class ProviderConstants
{
    /** @var string Name OpenFeature shows for this provider in logs and metadata */
    public const PROVIDER_NAME = 'wingify-openfeature-provider-php';

    /** @var string OpenFeature evaluation context field that selects a feature variable */
    public const VARIABLE_KEY_FIELD = 'key';

    /** @var string OpenFeature user id field mapped to Wingify `id` */
    public const TARGETING_KEY_FIELD = 'targetingKey';

    /** @var string Alternate user id field on the evaluation context */
    public const ID_FIELD = 'id';

    /** @var string Nested user object; `user.id` may supply the user id */
    public const USER_FIELD = 'user';

    /** @var string Legacy targeting attributes merged into customVariables */
    public const CUSTOM_ATTRIBUTES_FIELD = 'customAttributes';

    /** @var string Wingify targeting attributes bag */
    public const CUSTOM_VARIABLES_FIELD = 'customVariables';

    /** @var string Expected default value type for {@see \WingifyOpenFeatureProvider\WingifyProvider::resolveBooleanValue()} */
    public const DEFAULT_VALUE_TYPE_BOOL = 'bool';

    /** @var string Expected default value type for {@see \WingifyOpenFeatureProvider\WingifyProvider::resolveStringValue()} */
    public const DEFAULT_VALUE_TYPE_STRING = 'string';

    /** @var string Expected default value type for {@see \WingifyOpenFeatureProvider\WingifyProvider::resolveIntegerValue()} */
    public const DEFAULT_VALUE_TYPE_INT = 'int';

    /** @var string Expected default value type for {@see \WingifyOpenFeatureProvider\WingifyProvider::resolveFloatValue()} */
    public const DEFAULT_VALUE_TYPE_FLOAT = 'float';

    /** @var string Expected default value type for {@see \WingifyOpenFeatureProvider\WingifyProvider::resolveObjectValue()} */
    public const DEFAULT_VALUE_TYPE_OBJECT = 'object';

    /** @var string OpenFeature flag metadata key for input validation errors */
    public const VALIDATION_ERROR_METADATA_KEY = 'validationError';

    /**
     * Context attributes copied onto the Wingify SDK context as-is.
     *
     * @var string[]
     */
    public const WINGIFY_CONTEXT_FIELDS = [
        'userAgent',
        'ipAddress',
        self::CUSTOM_VARIABLES_FIELD,
        'variationTargetingVariables',
        'postSegmentationVariables',
        'bucketingSeed',
        'sessionId',
        'platformVariables',
        'isDevMode',
        '_wingify',
        '_vwo',
        'uuid',
    ];

    /**
     * @var string[]
     * @deprecated Use {@see WINGIFY_CONTEXT_FIELDS}
     */
    public const VWO_CONTEXT_FIELDS = self::WINGIFY_CONTEXT_FIELDS;
}