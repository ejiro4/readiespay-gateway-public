<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Exceptions\Api\NotFound;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Symfony\Component\Yaml\Yaml;

final class AdminOpenApiController extends Controller
{
    public function show(): JsonResponse
    {
        $path = base_path('docs/openapi.yaml');

        if (! is_file($path)) {
            throw new NotFound('OpenAPI spec file is not present on this deployment.');
        }

        $spec = Yaml::parseFile($path);

        return new JsonResponse($spec);
    }
}
