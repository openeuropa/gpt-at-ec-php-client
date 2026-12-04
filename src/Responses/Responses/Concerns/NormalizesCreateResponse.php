<?php

declare(strict_types=1);

namespace Openeuropa\GptAtEcPhpClient\Responses\Responses\Concerns;

trait NormalizesCreateResponse
{

    /**
     * Normalizes GPT@EC deviations from the OpenAI "responses" payload.
     *
     * - "created_at" is returned as a float (e.g. 1788534395.0) while OpenAI
     *   returns an integer timestamp.
     * - When a "json_schema" text format is requested, the API echoes the
     *   schema back under "text.format.schema_" instead of "text.format.schema".
     * - Some models (e.g. gpt-oss-120b) return "function_call" output items
     *   without a "status". See normalizeOutputItem().
     *
     * All of them make the OpenAI response hydration fail.
     *
     * @param array<array-key, mixed> $data
     *
     * @return array<array-key, mixed>
     */
    private static function normalizeCreateResponse(array $data): array
    {
        if (isset($data['created_at']) && is_float($data['created_at'])) {
            $data['created_at'] = (int) $data['created_at'];
        }

        if (isset($data['text']['format']['schema_']) && !isset($data['text']['format']['schema'])) {
            $data['text']['format']['schema'] = $data['text']['format']['schema_'];
            unset($data['text']['format']['schema_']);
        }

        if (isset($data['output']) && is_array($data['output'])) {
            // Function calls may come without status: copy the response's, or
            // "incomplete" if it stopped early.
            $itemStatus = match ($data['status'] ?? null) {
                'in_progress' => 'in_progress',
                'completed' => 'completed',
                default => 'incomplete',
            };

            foreach ($data['output'] as $key => $item) {
                if (is_array($item)) {
                    $data['output'][$key] = self::normalizeOutputItem($item, $itemStatus);
                }
            }
        }

        return $data;
    }

    /**
     * Normalizes GPT@EC deviations in an output item.
     *
     * @param array<array-key, mixed> $item
     * @param 'in_progress'|'completed'|'incomplete' $defaultStatus
     *
     * @return array<array-key, mixed>
     */
    private static function normalizeOutputItem(array $item, string $defaultStatus): array
    {
        if (($item['type'] ?? null) !== 'function_call') {
            return $item;
        }

        // In the "response.output_item.done" event, function calls may come
        // with their id as "item_id".
        if (!isset($item['id']) && isset($item['item_id'])) {
            $item['id'] = $item['item_id'];
        }

        // Function calls may come without status.
        if (!isset($item['status'])) {
            $item['status'] = $defaultStatus;
        }

        return $item;
    }

}
