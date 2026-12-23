<?php

declare(strict_types=1);

if (!defined('__TYPECHO_ROOT_DIR__')) {
    http_response_code(404);
    exit;
}

/**
 * 从快递短信正文中提取取件信息。只做纯函数式解析，
 * 不依赖数据库，便于单独测试和后续替换为 AI 解析。
 */
function xiaoguPackageParseSms(string $text): array
{
    $text = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    $result = [
        'is_package' => false,
        'source' => '',
        'code' => '',
        'location' => '',
        'locker' => '',
        'deadline' => '',
    ];
    if ($text === '') {
        return $result;
    }

    $source = '';
    if (preg_match('/^[【\[]([^】\]]{1,20})[】\]]/u', $text, $sourceMatch)) {
        $source = $sourceMatch[1];
    }

    $code = '';
    if (preg_match('/取件码(?:为|是|[:：])?\s*([0-9A-Za-z]+(?:-[0-9A-Za-z]+){0,2})/u', $text, $codeMatch)) {
        $code = strtoupper($codeMatch[1]);
    } elseif (preg_match('/凭\s*([0-9A-Za-z]+(?:-[0-9A-Za-z]+){0,2})\s*(?:扫码|取件|开门)/u', $text, $codeMatch)) {
        $code = strtoupper($codeMatch[1]);
    }

    $locker = '';
    // 允许「1号兔喜快递柜」这种号码与柜之间插入品牌名的情况。
    if (preg_match('/(?:^|[^\d])(\d{1,2})号(?:[^，,。]{0,6})?(?:快递柜|柜|储物柜|格子)/u', $text, $lockerMatch)) {
        $locker = $lockerMatch[1] . '号柜';
    }

    $location = '';
    // 无取件码的短信常写成“请凭此短信到 X 取件”，位置在“到”与“取件”之间。
    if (preg_match('/(?:到|在)(?!站)([^，,。]{2,}?取件)/u', $text, $locationMatch)) {
        $location = trim(preg_replace('/取件$/u', '', $locationMatch[1]));
    } elseif (preg_match('/已到达?([^，,。]+?)(?:[，,。]|取件码|$)/u', $text, $locationMatch)
        && trim($locationMatch[1]) !== '店') {
        $location = trim($locationMatch[1]);
    } elseif (preg_match('/已到([^，,。]+?)(?:[，,。]|取件码|$)/u', $text, $locationMatch)
        && trim($locationMatch[1]) !== '店') {
        $location = trim($locationMatch[1]);
    }

    $deadline = '';
    if (preg_match('/(\d{1,2}:\d{2})前/u', $text, $deadlineMatch)) {
        $deadline = $deadlineMatch[1];
    }

    // 只凭签名或“包裹”判定会把银行、验证码短信误判为快递。
    $hasCode = $code !== '';
    $hasPickup = mb_strpos($text, '取件') !== false
        || mb_strpos($text, '快递柜') !== false
        || mb_strpos($text, '驿站') !== false
        || mb_strpos($text, '凭此短信') !== false;
    $hasPackage = mb_strpos($text, '包裹') !== false || mb_strpos($text, '快件') !== false;
    $isPackage = $hasCode || ($hasPackage && $hasPickup);

    return [
        'is_package' => $isPackage,
        'source' => $source,
        'code' => $code,
        'location' => $location,
        'locker' => $locker,
        'deadline' => $deadline,
    ];
}

/**
 * 把短信里的「23:59 前」换算成绝对时间。跨过午夜时顺延到次日，
 * 因为短信到达时若已过该时刻，截止时间只能是次日。
 */
function xiaoguPackageResolveDeadline(string $deadline, \DateTimeImmutable $now): ?string
{
    if (!preg_match('/^(\d{1,2}):(\d{2})$/D', $deadline, $matches)) {
        return null;
    }
    $hour = (int) $matches[1];
    $minute = (int) $matches[2];
    if ($hour > 23 || $minute > 59) {
        return null;
    }

    $candidate = $now->setTime($hour, $minute);
    if ($candidate <= $now) {
        $candidate = $candidate->modify('+1 day');
    }
    return $candidate->format('Y-m-d H:i:s');
}

/**
 * 计算提醒时间：优先用短信里的截止时刻，否则按到达时间加固定小时数。
 */
function xiaoguPackageRemindAt(array $parsed, \DateTimeImmutable $now, int $defaultHours): string
{
    if ($parsed['deadline'] !== '') {
        $resolved = xiaoguPackageResolveDeadline($parsed['deadline'], $now);
        if ($resolved !== null) {
            return $resolved;
        }
    }
    return $now->modify(sprintf('+%d hours', max(0, $defaultHours)))->format('Y-m-d H:i:s');
}
