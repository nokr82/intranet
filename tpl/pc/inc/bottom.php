<?php
/**
 * 공통 하단 (관리자형 레이아웃 끝)
 */
use App\func\CommonClass As C;
?>
            </div>
        </section>
    </div>

    <footer class="main-footer small">
        &copy; <?= date('Y') ?> <?= C::h( $setting['cCompanyName'] ) ?>
    </footer>
</div>

<script src="/plugins/jquery/jquery.min.js"></script>
<script src="/plugins/bootstrap/bootstrap.bundle.min.js"></script>
<script src="/plugins/adminlte/adminlte.min.js"></script>
<script>
    // ajax POST 에 CSRF 토큰 자동 첨부
    $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': <?= json_encode($cCsrfToken) ?> } });
</script>
<?php foreach ((isset($aPageJs) && is_array($aPageJs) ? $aPageJs : []) As $cJs) { ?>
<script src="<?= C::h($cJs) ?>"></script>
<?php } ?>
<script src="/js/notify.js?v=1"></script>
<script src="/js/common.js?v=4"></script>
</body>
</html>
