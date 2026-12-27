<?php
namespace skeeks\cms\search\services;

use yii\db\Expression;

/** Bounded, literal multi-word matching shared by storefront suggest providers. */
final class SuggestQuery
{
    public static function normalize($value): string
    {
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
            return '';
        }
        return mb_substr(trim(preg_replace('/\s+/u', ' ', $value)), 0, 120);
    }

    public static function words(string $value): array
    {
        preg_match_all('/[\p{L}\p{N}]+/u', mb_strtolower($value), $matches);
        return array_slice($matches[0], 0, 5);
    }

    public static function isProductId(string $text): bool
    {
        return (bool) preg_match('/^[1-9][0-9]{0,9}$/D', $text);
    }

    /** Keep the ID alternative inside existing site/visibility constraints. */
    public static function applyProduct($query, string $text, array $columns, string $titleColumn, string $idColumn, bool $allSpellings = true): void
    {
        $match = new \yii\db\Query();
        $matcher = $allSpellings ? 'applyAll' : 'apply';
        self::$matcher($match, $text, $columns, $titleColumn);
        if (self::isProductId($text)) {
            $query->andWhere(['or', [$idColumn => $text], $match->where]);
            $query->orderBy(new Expression("CASE WHEN $idColumn = :sxProductId THEN 0 ELSE 1 END", [':sxProductId' => $text]));
            $query->addOrderBy($match->orderBy);
        } else {
            $query->andWhere($match->where)->orderBy($match->orderBy);
        }
    }

    /** Bounded Russian-to-Latin spellings, independent of the intl extension. */
    public static function alternatives(string $text): array
    {
        $text = mb_strtolower($text);
        if (!preg_match('/[а-яё]/u', $text)) {
            return [];
        }
        $map = array_combine(
            preg_split('//u', 'абвгдеёжзийклмнопрстуфхцчшщъыьэюя', -1, PREG_SPLIT_NO_EMPTY),
            ['a','b','v','g','d','e','e','zh','z','i','y','k','l','m','n','o','p','r','s','t','u','f','h','ts','ch','sh','sch','','y','','e','yu','ya']
        );
        $maps = [$map, array_replace($map, ['й'=>'i', 'х'=>'kh', 'ц'=>'c', 'щ'=>'shch', 'ю'=>'iu', 'я'=>'ia'])];
        $variants = [strtr($text, $maps[0]), strtr($text, $maps[1])];
        if (mb_strpos($text, 'дж') !== false) {
            // Match foreign names such as Privilege and Jungle without losing dzh.
            // strtr handles the whole digraph before individual letters; at most six variants.
            foreach (['g', 'j'] as $digraph) {
                foreach ($maps as $spellingMap) {
                    $variants[] = strtr($text, array_merge($spellingMap, ['дж' => $digraph]));
                }
            }
        }
        return array_values(array_filter(array_unique($variants), static function ($value) use ($text) {
            return $value !== $text && mb_strlen($value) >= 2 && self::words($value);
        }));
    }

    /** SQL union before pagination: one row per entity across all spellings. */
    public static function applyAll($query, string $text, array $columns, string $titleColumn): void
    {
        $conditions = ['or'];
        $original = null;
        foreach (array_merge([$text], self::alternatives($text)) as $variant) {
            $match = new \yii\db\Query();
            self::apply($match, $variant, $columns, $titleColumn);
            $conditions[] = $match->where;
            $original = $original ?: $match;
        }
        $query->andWhere($conditions);
        $params = [];
        $sql = \Yii::$app->db->queryBuilder->buildCondition($original->where, $params);
        $names = [];
        $rankParams = [];
        foreach ($params as $name => $value) {
            $names[$name] = ':sxRank'.count($names);
            $rankParams[$names[$name]] = $value;
        }
        $query->orderBy(new Expression('CASE WHEN '.strtr($sql, $names).' THEN 0 ELSE 1 END', $rankParams));
        $exact = $prefix = $titleParams = [];
        foreach (array_merge([$text], self::alternatives($text)) as $index => $variant) {
            $exact[] = "LOWER($titleColumn) = :sxTitle$index";
            $prefix[] = "LOWER($titleColumn) LIKE :sxPrefix$index";
            $titleParams[":sxTitle$index"] = mb_strtolower($variant);
            $titleParams[":sxPrefix$index"] = strtr(mb_strtolower($variant), ['\\'=>'\\\\', '%'=>'\\%', '_'=>'\\_']).'%';
        }
        $query->addOrderBy(new Expression('CASE WHEN '.implode(' OR ', $exact).' THEN 0 WHEN '.implode(' OR ', $prefix).' THEN 1 ELSE 2 END', $titleParams));
    }

    /** The word itself and its x/х, ё/е variants. */
    public static function spellings(string $word): array
    {
        return array_values(array_unique([$word, strtr($word, ['х' => 'x', 'ё' => 'е']), strtr($word, ['x' => 'х', 'ё' => 'е'])]));
    }

    /** @param array $columns names of columns; a closure gets a word and returns the condition itself */
    public static function apply($query, string $text, array $columns, string $titleColumn): void
    {
        $words = self::words($text);
        if (!$words) {
            $query->andWhere('0=1');
            return;
        }
        foreach ($words as $word) {
            $or = ['or'];
            foreach ($columns as $column) {
                foreach (self::spellings($word) as $spelling) {
                    $or[] = $column instanceof \Closure ? $column($spelling) : ['like', $column, $spelling];
                }
            }
            $query->andWhere($or);
        }
        $prefix = strtr(mb_strtolower($text), ['\\' => '\\\\', '%' => '\\%', '_' => '\\_']).'%';
        $query->orderBy(new Expression(
            "CASE WHEN LOWER({$titleColumn}) = :sxExact THEN 0 WHEN LOWER({$titleColumn}) LIKE :sxPrefix THEN 1 ELSE 2 END",
            [':sxExact' => mb_strtolower($text), ':sxPrefix' => $prefix]
        ));
    }
}
