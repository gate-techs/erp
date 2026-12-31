<?php

namespace Modules\Accounting\Repositories\Concerns;

/**
 * Search box of the reports: every word has to be found, each one in any of the columns.
 */
trait SearchesByWords
{
    //--------------------------------------------------
    /**
     * @param  callable(mixed $query, string $like, string $word): void  $matchWord  adds the "or" conditions of one word
     */
    protected function whereEveryWord($query, string $search, callable $matchWord)
    {
        foreach (preg_split('/\s+/u', trim($search), -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $query->where(fn ($either) => $matchWord($either, '%' . addcslashes($word, '\\%_') . '%', $word));
        }

        return $query;
    }
}
