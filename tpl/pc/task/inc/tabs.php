<?php
/**
 * 업무 상단 탭 (세 화면 공통)
 * 사용 변수 : $cTab ( my | project | dept )
 */
$aTabList = [
    'my'      => [ '/task',         '내 할 일', 'fa-check-square' ],
    'project' => [ '/task/project', '프로젝트', 'fa-columns' ],
    'dept'    => [ '/task/dept',    '부서 현황', 'fa-chart-bar' ],
];
?>
<nav class="tk-tabs">
    <?php foreach ($aTabList As $cKey => $aTabItem) { ?>
    <a class="<?= $cTab == $cKey ? 'active' : '' ?>" href="<?= $aTabItem[0] ?>"><i class="fas <?= $aTabItem[2] ?>"></i><?= $aTabItem[1] ?></a>
    <?php } ?>
</nav>
