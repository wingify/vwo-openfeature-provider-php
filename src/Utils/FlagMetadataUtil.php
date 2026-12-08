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

namespace WingifyOpenFeatureProvider\Utils;

use WingifyOpenFeatureProvider\Constants\ProviderConstants;
use wingify\Utils\GetFlagResultUtil;

/**
 * Builds OpenFeature flag metadata from a Wingify {@see GetFlagResultUtil}.
 */
final class FlagMetadataUtil
{
    /**
     * Extracts sessionId and uuid metadata from a successful flag evaluation.
     *
     * @param GetFlagResultUtil $flag Wingify flag evaluation result
     *
     * @return array<string, bool|int|float|string> Metadata map with optional sessionId and uuid
     */
    public static function build(GetFlagResultUtil $flag): array
    {
        $metadata = [];

        $sessionId = $flag->getSessionId();
        if (is_int($sessionId)) {
            $metadata['sessionId'] = $sessionId;
        }

        $uuid = $flag->getUuid();
        if (is_string($uuid) && $uuid !== '') {
            $metadata['uuid'] = $uuid;
        }

        return $metadata;
    }

    /**
     * Builds flag metadata that records an input validation error message.
     *
     * @param string $message Human-readable validation failure message
     *
     * @return array<string, string> Metadata map containing the validation error message
     */
    public static function withValidationError(string $message): array
    {
        return [ProviderConstants::VALIDATION_ERROR_METADATA_KEY => $message];
    }
}
