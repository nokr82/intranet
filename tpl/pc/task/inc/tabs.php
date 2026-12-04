<?php
/**
 * 업무 상단 탭 (세 화면 공통)
 * 사용 변수 : $cTab ( my | project | dept )
 */
$aTabList = [
    'my'      => [ '/task',         '내 할 일' ],
    'project' => [ '/task/project', '프로젝트' ],
    'dept'    => [ '/task/dept',    '부서 현황' ],
];
?>
<ul class="nav nav-tabs mb-3">
    <?php foreach ($aTabList As $cKey => $aTabItem) { ?>
    <li class="nav-item">
        <a class="nav-link <?= $cTab == $cKey ? 'active' : '' ?>" href="<?= $aTabItem[0] ?>"><?= $aTabItem[1] ?></a>
    </li>
    <?php } ?>
</ul>
