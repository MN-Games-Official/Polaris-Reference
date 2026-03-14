<?php
// private/src/RnkParser.php
// Parser for .rnkcntpolar rank center files, similar to AstParser for .astappcnt

class RnkParser {
    public function parse(string $content): ?array {
        $lines = explode("\n", $content);
        $config = [];
        $currentSection = null;
        $braceLevel = 0;
        $inRanks = false;
        $ranks = [];

        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line) || strpos($line, '//') === 0) continue;

            if (preg_match('/^RANKCENTER\s*\{$/', $line)) {
                $currentSection = 'rankcenter';
                $braceLevel++;
                continue;
            }

            if ($line === '{') {
                $braceLevel++;
                continue;
            }

            if ($line === '}') {
                $braceLevel--;
                if ($braceLevel === 0) {
                    $currentSection = null;
                }
                continue;
            }

            if ($currentSection === 'rankcenter') {
                if (preg_match('/^(\w+):\s*"([^"]*)";$/', $line, $m)) {
                    $key = $m[1];
                    $value = $m[2];
                    if ($key === 'group_id' || $key === 'universe_id') {
                        $config[$key] = (int)$value;
                    } else {
                        $config[$key] = $value;
                    }
                } elseif (preg_match('/^ranks:\s*\[$/', $line)) {
                    $inRanks = true;
                } elseif ($inRanks && $line === '];') {
                    $inRanks = false;
                    $config['ranks'] = $ranks;
                } elseif ($inRanks && preg_match('/^\{$/', $line)) {
                    $rank = [];
                } elseif ($inRanks && preg_match('/^\},?$/', $line)) {
                    $ranks[] = $rank;
                } elseif ($inRanks && preg_match('/^(\w+):\s*"([^"]*)";$/', $line, $m)) {
                    $key = $m[1];
                    $value = $m[2];
                    if (in_array($key, ['rank_id', 'gamepass_id', 'price'])) {
                        $rank[$key] = (int)$value;
                    } elseif ($key === 'is_for_sale' || $key === 'regional_pricing') {
                        $rank[$key] = $value === 'true';
                    } else {
                        $rank[$key] = $value;
                    }
                }
            }
        }

        return $config;
    }

    public function serialize(array $config): string {
        $output = "RANKCENTER {\n";
        foreach ($config as $key => $value) {
            if ($key === 'ranks') continue;
            if (is_int($value)) {
                $output .= "  {$key}: \"{$value}\";\n";
            } else {
                $output .= "  {$key}: \"{$value}\";\n";
            }
        }
        $output .= "  ranks: [\n";
        foreach ($config['ranks'] ?? [] as $rank) {
            $output .= "    {\n";
            foreach ($rank as $k => $v) {
                if (is_bool($v)) {
                    $v = $v ? 'true' : 'false';
                }
                $output .= "      {$k}: \"{$v}\";\n";
            }
            $output .= "    },\n";
        }
        $output .= "  ];\n";
        $output .= "}\n";
        return $output;
    }
}
?>