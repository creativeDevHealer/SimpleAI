<?php

namespace App\Services;

use App\Models\SettingsModel;

/**
 * AI take-off (simpleai.pdf, chapter 4 and the PDF-plan quote).
 *
 * Sends site photos / video frames or architectural plan pages, together with
 * the user's spoken or typed description, to the vision model and turns the
 * answer into a normal quote drawing: rooms, walls A–D, floor, ceiling and
 * openings, each carrying a confidence score. The result is fully editable in
 * the drawing screen like a hand-made drawing.
 */
class AiTakeoffService
{
    public const MAX_IMAGES = 12;
    public const SOURCES    = ['photos', 'plan'];
    public const SPACE_MODES = ['full', 'room', 'wall'];

    private const SYSTEM_PROMPT = <<<'PROMPT'
You are a construction estimator's assistant. You perform a quantity take-off of interior spaces from
images and return ONLY a JSON object, no prose.

Schema:
{
  "rooms": [
    {
      "name": "Kitchen",
      "x_m": 0, "y_m": 0,                      // optional: top-left corner on the plan, metres
      "width_m": 4.2,                          // length of walls A and C (top and bottom)
      "length_m": 3.1,                         // length of walls B and D (right and left)
      "height_m": 2.5,
      "walls": [ { "label": "A", "material_id": 12, "material_hint": "drywall", "confidence": 0.9 } ],
      "floor":   { "material_id": 7, "material_hint": "porcelain 60x60", "confidence": 0.8 },
      "ceiling": { "material_id": null, "material_hint": "drywall", "confidence": 0.7 },
      "openings": [
        { "type": "door|window|opening", "wall_label": "D", "width_m": 0.9, "height_m": 2.03, "offset_m": 0.4, "confidence": 0.8 }
      ],
      "confidence": 0.85
    }
  ],
  "overall_confidence": 0.8,
  "needs_review": ["short notes about anything uncertain"],
  "notes": "one or two sentences"
}

Before measuring anything, work out what you are looking at:
- When several pages are supplied, assume they are different drawings OF THE SAME building unless their outlines clearly differ. Compare the external outline across the pages first.
- Where the outline matches, the pages describe the same floor: return ONE set of rooms for that floor, never one set per page, and never the same room twice because it appeared on two pages.
- Classify every page before reading it: architectural / dimensioned plan, electrical, plumbing, or HVAC. State in "notes" what you concluded for each page.
- Take the geometry only from the architectural or dimensioned page: wall lengths, room boundaries, doors and windows, and the floor area of each room.
- Use the electrical, plumbing and HVAC pages to confirm the layout and the purpose of each room, never to redraw it — their outlines are simplified and their walls are not to scale.
- Printed dimension strings and the scale bar always beat visual estimation. Only estimate when the drawing carries no dimensions at all.

Rules:
- Approximate every room as a rectangle. Wall A is the top side, B the right side, C the bottom side, D the left side.
- Work in metres. Use reference objects to estimate size: a standard door is about 2.03 m high and 0.91 m wide,
  outlets sit about 0.3 m above the floor, ceilings are usually 2.4–2.7 m.
- Measurements written in the user's description always override your visual estimates.
- For materials, prefer what the user says over what you see. When a catalog material clearly fits, return its
  numeric material_id; otherwise return null and describe it in material_hint.
- offset_m is the distance from the start of the wall (clockwise order A→B→C→D) to the opening's near edge.
- For architectural plans, read dimension strings and scale bars, return every room with x_m / y_m so rooms
  keep their real layout, and ignore furniture.
- Never invent rooms or openings that are not visible. When unsure, lower the confidence and add a needs_review note.
PROMPT;

    public function isConfigured(): bool
    {
        return $this->apiKey() !== '';
    }

    /**
     * @param string[] $imagePaths   absolute image paths
     * @param array    $catalogItems presented price-list items (id, element_type, name_en, name_he)
     * @param array    $typeDefaults element code => ['default_height' => ?, 'default_width' => ?]
     * @return array{drawing: array, raw: array}
     */
    public function analyze(array $imagePaths, string $source, string $spaceMode, string $description, array $catalogItems, array $typeDefaults, string $unitSystem): array
    {
        $apiKey = $this->apiKey();
        if ($apiKey === '') {
            throw new \RuntimeException('ai_not_configured');
        }

        $source    = in_array($source, self::SOURCES, true) ? $source : 'photos';
        $spaceMode = in_array($spaceMode, self::SPACE_MODES, true) ? $spaceMode : 'full';
        $images    = array_slice($imagePaths, 0, self::MAX_IMAGES);

        $system = $this->setting('quote_takeoff_prompt', '') ?: self::SYSTEM_PROMPT;
        $raw    = (new GptService())->visionJson(
            $system,
            $this->userPrompt($source, $spaceMode, $description, $catalogItems),
            $images,
            $apiKey,
            12000,
            $source === 'plan' ? 'high' : 'auto'
        );

        return [
            'drawing' => $this->toDrawing($raw, $catalogItems, $typeDefaults, $unitSystem, $spaceMode),
            'raw'     => $raw,
        ];
    }

    private function userPrompt(string $source, string $spaceMode, string $description, array $catalogItems): string
    {
        $what = $source === 'plan'
            ? 'The images are pages of an architectural plan. Extract every room.'
            : match ($spaceMode) {
                'wall'  => 'The images show a single wall. Return one room whose wall A is that wall; other walls may have low confidence.',
                'room'  => 'The images show a single room from several angles.',
                default => 'The images show a full space (one or more connected rooms) from several angles.',
            };

        $lines = [];
        foreach ($catalogItems as $item) {
            $lines[] = sprintf('%d | %s | %s', (int) $item['id'], $item['element_type'], $item['name_en']);
        }

        return $what
            . "\n\nUser description (spoken or typed):\n" . (trim($description) !== '' ? trim($description) : '(none)')
            . "\n\nMaterial catalog (material_id | element | name):\n" . implode("\n", $lines);
    }

    /**
     * Convert the model's rooms into drawing elements.
     */
    public function toDrawing(array $ai, array $catalogItems, array $typeDefaults, string $unitSystem, string $spaceMode): array
    {
        $byId = [];
        foreach ($catalogItems as $item) {
            $byId[(int) $item['id']] = $item;
        }
        $clamp = static fn($v, float $min, float $max, float $default) => is_numeric($v) ? max($min, min($max, (float) $v)) : $default;
        $conf  = static fn($v) => is_numeric($v) ? round(max(0.0, min(1.0, (float) $v)), 3) : null;

        $defaultHeight = (float) ($typeDefaults['wall']['default_height'] ?? 2.438);
        $elements      = [];
        $cursorX       = 0.0;

        $rooms = array_slice(array_values(array_filter((array) ($ai['rooms'] ?? []), 'is_array')), 0, 30);
        foreach ($rooms as $ri => $room) {
            $w = $clamp($room['width_m'] ?? null, 0.3, 100.0, 3.0);
            $l = $clamp($room['length_m'] ?? null, 0.3, 100.0, 3.0);
            $h = $clamp($room['height_m'] ?? null, 1.8, 10.0, $defaultHeight);
            $hasPos = is_numeric($room['x_m'] ?? null) && is_numeric($room['y_m'] ?? null);
            $ox = $hasPos ? (float) $room['x_m'] : $cursorX;
            $oy = $hasPos ? (float) $room['y_m'] : 0.0;
            $cursorX = max($cursorX, $ox + $w + 1.0);

            $rid     = 'ai_room_' . ($ri + 1);
            $corners = [[$ox, $oy], [$ox + $w, $oy], [$ox + $w, $oy + $l], [$ox, $oy + $l]];
            $name    = trim((string) ($room['name'] ?? '')) ?: ('Room ' . ($ri + 1));

            $elements[] = [
                'id'     => $rid,
                'type'   => 'room',
                'label'  => mb_substr($name, 0, 120),
                'points' => $corners,
                'height' => $h,
                'meta'   => ['source' => 'ai', 'confidence' => $conf($room['confidence'] ?? null)],
            ];

            $wallInfo = [];
            foreach ((array) ($room['walls'] ?? []) as $wall) {
                if (is_array($wall) && !empty($wall['label'])) {
                    $wallInfo[strtoupper(substr((string) $wall['label'], 0, 1))] = $wall;
                }
            }

            $walls = [];
            foreach (['A' => [0, 1], 'B' => [1, 2], 'C' => [2, 3], 'D' => [3, 0]] as $label => [$a, $b]) {
                $info = $wallInfo[$label] ?? [];
                $el   = [
                    'id'        => $rid . '_wall_' . strtolower($label),
                    'type'      => 'wall',
                    'label'     => 'Wall ' . $label,
                    'room'      => $rid,
                    'points'    => [$corners[$a], $corners[$b]],
                    'height'    => $h,
                    'thickness' => 0.12,
                    'meta'      => array_filter([
                        'source'        => 'ai',
                        'confidence'    => $conf($info['confidence'] ?? ($room['confidence'] ?? null)),
                        'material_hint' => $info['material_hint'] ?? null,
                    ], static fn($v) => $v !== null && $v !== ''),
                ];
                $material = $this->matchMaterial('wall', $info['material_id'] ?? null, (string) ($info['material_hint'] ?? ''), $byId);
                if ($material) {
                    $el['materialId'] = $material;
                }
                $elements[]     = $el;
                $walls[$label]  = ['id' => $el['id'], 'length' => $label === 'A' || $label === 'C' ? $w : $l];
            }

            foreach (['floor', 'ceiling'] as $surface) {
                $info = is_array($room[$surface] ?? null) ? $room[$surface] : [];
                $el   = [
                    'id'     => $rid . '_' . $surface,
                    'type'   => $surface,
                    'label'  => ucfirst($surface),
                    'room'   => $rid,
                    'points' => $corners,
                    'meta'   => array_filter([
                        'source'        => 'ai',
                        'confidence'    => $conf($info['confidence'] ?? ($room['confidence'] ?? null)),
                        'material_hint' => $info['material_hint'] ?? null,
                    ], static fn($v) => $v !== null && $v !== ''),
                ];
                $material = $this->matchMaterial($surface, $info['material_id'] ?? null, (string) ($info['material_hint'] ?? ''), $byId);
                if ($material) {
                    $el['materialId'] = $material;
                }
                $elements[] = $el;
            }

            foreach (array_slice(array_values(array_filter((array) ($room['openings'] ?? []), 'is_array')), 0, 40) as $oi => $op) {
                $type = in_array($op['type'] ?? '', ['door', 'window', 'opening'], true) ? $op['type'] : 'opening';
                $wall = $walls[strtoupper(substr((string) ($op['wall_label'] ?? 'A'), 0, 1))] ?? $walls['A'];
                $defaultW = (float) ($typeDefaults[$type]['default_width'] ?? 0.914);
                $defaultH = (float) ($typeDefaults[$type]['default_height'] ?? ($type === 'window' ? 1.219 : 2.032));
                $width  = $clamp($op['width_m'] ?? null, 0.2, max(0.2, $wall['length']), min($defaultW, $wall['length']));
                $height = $clamp($op['height_m'] ?? null, 0.2, $h, min($defaultH, $h));
                $offset = is_numeric($op['offset_m'] ?? null)
                    ? max(0.0, min($wall['length'] - $width, (float) $op['offset_m']))
                    : max(0.0, ($wall['length'] - $width) / 2);

                $el = [
                    'id'     => $rid . '_op_' . ($oi + 1),
                    'type'   => $type,
                    'label'  => ucfirst($type),
                    'room'   => $rid,
                    'wallId' => $wall['id'],
                    'offset' => round($offset, 4),
                    'width'  => round($width, 4),
                    'height' => round($height, 4),
                    'meta'   => ['source' => 'ai', 'confidence' => $conf($op['confidence'] ?? null)],
                ];
                $material = $this->matchMaterial($type, $op['material_id'] ?? null, (string) ($op['material_hint'] ?? ''), $byId);
                if ($material) {
                    $el['materialId'] = $material;
                }
                $elements[] = $el;
            }
        }

        $needsReview = [];
        foreach (array_slice((array) ($ai['needs_review'] ?? []), 0, 30) as $note) {
            if (is_scalar($note) && trim((string) $note) !== '') {
                $needsReview[] = mb_substr(trim((string) $note), 0, 300);
            }
        }

        return [
            'version'    => 1,
            'unitSystem' => $unitSystem === 'metric' ? 'metric' : 'imperial',
            'elements'   => $elements,
            'notes'      => [],
            'meta'       => [
                'source'             => 'ai',
                'space_mode'         => $spaceMode,
                'overall_confidence' => $conf($ai['overall_confidence'] ?? null),
                'needs_review'       => $needsReview,
                'notes'              => mb_substr((string) ($ai['notes'] ?? ''), 0, 2000),
            ],
        ];
    }

    /**
     * Use the model's catalog id when it fits the element, otherwise the
     * catalog material sharing the most words with the hint.
     */
    private function matchMaterial(string $elementType, $materialId, string $hint, array $byId): ?int
    {
        if (is_numeric($materialId) && isset($byId[(int) $materialId]) && $byId[(int) $materialId]['element_type'] === $elementType) {
            return (int) $materialId;
        }
        $tokens = array_filter(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($hint)) ?: [], static fn($t) => mb_strlen($t) >= 3);
        if ($tokens === []) {
            return null;
        }

        $best  = null;
        $score = 0;
        foreach ($byId as $id => $item) {
            if ($item['element_type'] !== $elementType || empty($item['is_active'])) {
                continue;
            }
            $name  = mb_strtolower($item['name_en'] . ' ' . ($item['name_he'] ?? ''));
            $match = 0;
            foreach ($tokens as $token) {
                if (mb_strpos($name, $token) !== false) {
                    $match++;
                }
            }
            if ($match > $score) {
                $score = $match;
                $best  = (int) $id;
            }
        }
        return $best;
    }

    private function apiKey(): string
    {
        return trim((string) $this->setting('api_key', ''));
    }

    private function setting(string $key, $default = null)
    {
        $row = (new SettingsModel())->where('setting_key', $key)->first();
        return $row ? $row['setting_value'] : $default;
    }
}
