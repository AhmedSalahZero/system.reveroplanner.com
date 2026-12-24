<?php

return [
    'read_only' => 'Only the company admin can change Statistica data.',
    'series_created' => 'Series ":name" created.',
    'series_updated' => 'Series ":name" updated.',
    'series_deleted' => 'Series ":name" deleted.',
    'entry_saved' => 'Entry saved.',
    'entry_updated' => 'Entry updated.',
    'entry_deleted' => 'Entry deleted.',
    'entries_deleted' => ':count entries deleted.',
    'date_taken' => 'This series already has a value on that date.',
    'file_type' => 'Only CSV or Excel (.xlsx / .xls) files are accepted.',
    'file_unreadable' => 'This file cannot be read. Save it again as CSV or Excel (.xlsx) and try once more.',
    'file_no_rows' => 'No values were found in this file. Put the date in the first column and the value in the second, under a heading row.',
    'file_too_long' => 'The file goes past row :max. Delete the empty rows under the values, or split it into smaller files.',
    'imported' => ':imported entries imported, :skipped skipped.',
    'mv_target_missing' => 'The series to forecast was not found.',
    'mv_target_short' => 'The series to forecast needs at least 4 entries.',
    'mv_no_predictors' => 'No valid predictor series found.',
    'mv_overlap' => 'The series share too few dates (:found found, at least :needed needed). Choose series that have values on more of the same dates.',
    'mv_collinear' => 'The chosen predictors move together too closely to tell them apart. Remove one of them and try again.',
];
