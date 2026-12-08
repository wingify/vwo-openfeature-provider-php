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

namespace WingifyOpenFeatureProvider\Tests\Helpers;

use wingify\Models\VariableModel;
use wingify\Utils\GetFlagResultUtil;

/**
 * Factory for Wingify {@see GetFlagResultUtil} fixtures used in unit tests.
 */
final class FlagFactory
{
    /**
     * Creates a flag result with optional variables and session metadata.
     *
     * @param array<string, mixed> $variables Map of variable key => value
     */
    public static function create(
        bool $enabled = true,
        array $variables = [],
        ?int $sessionId = null,
        ?string $uuid = null
    ): GetFlagResultUtil {
        $models = [];
        foreach ($variables as $key => $value) {
            $model = new VariableModel();
            $model->setKey($key);
            $model->setValue($value);
            $models[] = $model;
        }

        return new GetFlagResultUtil($enabled, $models, true, $sessionId, $uuid);
    }
}
