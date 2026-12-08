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

/**
 * Stand-in for a broken Wingify client without {@see \wingify\WingifyClient::getFlag()}.
 *
 * PHP subclasses always inherit {@see \wingify\WingifyClient::getFlag()}, so this helper
 * models a plain object used to exercise constructor contract checks.
 */
final class WingifyClientWithoutGetFlagTestDouble
{
    /**
     * Returns an anonymous object that does not implement getFlag().
     */
    public static function create(): object
    {
        return new class {};
    }
}
