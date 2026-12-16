<?php foreach ($sortableHeaders as $field => $label): ?>
    <?php
    $isSorted = $sort === $field;
    $nextDirection = $isSorted && $direction === 'asc' ? 'desc' : 'asc';
    $sortQuery = http_build_query(array_replace($sortQueryParams ?? $_GET, ['sort' => $field, 'dir' => $nextDirection]));
    $sortArrow = $isSorted ? ($direction === 'asc' ? '↑' : '↓') : '↕';
    ?>
    <th scope="col"<?= $isSorted ? ($direction === 'asc' ? ' aria-sort="ascending"' : ' aria-sort="descending"') : '' ?>>
        <a class="table-sort-link" href="?<?= htmlspecialchars($sortQuery, ENT_QUOTES, 'UTF-8') ?>"
           aria-label="<?= $nextDirection === 'asc' ? 'Αύξουσα ταξινόμηση' : 'Φθίνουσα ταξινόμηση' ?> κατά <?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>">
            <span class="table-sort-label"><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></span>
            <span class="table-sort-arrow" aria-hidden="true"><?= $sortArrow ?></span>
        </a>
    </th>
<?php endforeach; ?>
