<?php

declare(strict_types=1);

namespace app\service\modeling;

use think\facade\Cache;

class PlanStore
{
    private const TTL    = 1800;
    private const PREFIX = 'modeling_plan_';

    public static function put(array $plan): string
    {
        $id = 'mdl_' . bin2hex(random_bytes(8));
        Cache::set(self::PREFIX . $id, $plan, self::TTL);
        return $id;
    }

    public static function take(string $id): ?array
    {
        $plan = self::peek($id);
        if ($plan !== null) {
            Cache::delete(self::PREFIX . $id);
        }
        return $plan;
    }

    public static function peek(string $id): ?array
    {
        if ($id === '') {
            return null;
        }
        $plan = Cache::get(self::PREFIX . $id);
        return is_array($plan) ? $plan : null;
    }
}
