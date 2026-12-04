<?php
/**
 * 업무 상세 모달 (등록·수정·댓글) — 내용은 public/js/task.js 의 TaskModal 이 채운다
 * 사용 변수 : $aPriorityName (우선순위 이름)
 * 상태 이름은 TaskModel::$aStatusName 사용
 */
use App\func\CommonClass As C;
use App\task\TaskModel;
?>
<div class="modal fade" id="taskModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="taskModalTitle">업무</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="닫기"><span aria-hidden="true">&times;</span></button>
            </div>
            <form id="taskForm" autocomplete="off">
                <div class="modal-body">
                    <input type="hidden" name="nIdx" id="taskIdx" value="0">
                    <input type="hidden" name="nProjectIdx" id="taskProjectIdx" value="0">

                    <div class="small text-muted mb-2" id="taskProjectName"></div>

                    <div class="form-group">
                        <label for="taskTitle">제목</label>
                        <input type="text" class="form-control" name="cTitle" id="taskTitle" maxlength="200" required>
                    </div>
                    <div class="form-group">
                        <label for="taskContent">내용</label>
                        <textarea class="form-control" name="txContent" id="taskContent" rows="5"></textarea>
                    </div>

                    <div class="form-row">
                        <div class="form-group col-md-4">
                            <label for="taskStatus">상태</label>
                            <select class="form-control" name="emStatus" id="taskStatus">
                                <?php foreach (TaskModel::$aStatusName As $cKey => $cName) { ?>
                                <option value="<?= C::h( $cKey ) ?>"><?= C::h( $cName ) ?></option>
                                <?php } ?>
                            </select>
                        </div>
                        <div class="form-group col-md-4">
                            <label for="taskPriority">우선순위</label>
                            <select class="form-control" name="emPriority" id="taskPriority">
                                <?php foreach (TaskModel::$aPriorityName As $cKey => $cName) { ?>
                                <option value="<?= C::h( $cKey ) ?>" <?= $cKey == 'NORMAL' ? 'selected' : '' ?>><?= C::h( $cName ) ?></option>
                                <?php } ?>
                            </select>
                        </div>
                        <div class="form-group col-md-4">
                            <label for="taskDue">마감일</label>
                            <input type="date" class="form-control" name="dDue" id="taskDue">
                        </div>
                    </div>

                    <!-- 프로젝트 업무 : 담당자 선택 -->
                    <div class="form-group" id="taskAssignBox">
                        <label for="taskAssign">담당자</label>
                        <select class="form-control" name="nAssignIdx" id="taskAssign"></select>
                    </div>

                    <!-- 개인 할 일 : 부서 공개 -->
                    <div class="form-group" id="taskShareBox">
                        <div class="custom-control custom-checkbox">
                            <input type="checkbox" class="custom-control-input" id="taskShare" value="Y">
                            <label class="custom-control-label" for="taskShare">부서 공개 (같은 부서원이 볼 수 있음)</label>
                        </div>
                    </div>

                    <div class="form-group" id="taskNotifyBox">
                        <label>완료 시 알림 받을 사람 <span class="text-muted small">(선택 안 해도 됩니다)</span></label>
                        <div class="border rounded p-2" id="taskNotifyList" style="max-height:140px; overflow-y:auto;"></div>
                    </div>

                    <!-- 첨부 : 저장된 업무에서만 즉시 업로드 (목록은 task.js 가 채움) -->
                    <div class="form-group" id="taskFileBox">
                        <label>첨부 <span class="badge badge-light" id="taskFileCnt">0</span></label>
                        <div class="small text-muted" id="taskFileNew" style="display:none;">저장 후 첨부할 수 있습니다.</div>
                        <ul class="list-unstyled mb-2" id="taskFileList"></ul>
                        <div id="taskFileAdd" style="display:none;">
                            <input type="file" id="taskFileInput" multiple style="display:none;">
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="btnTaskFile"><i class="fas fa-paperclip"></i> 파일 첨부</button>
                            <span class="small text-muted ml-2" id="taskFileMsg"></span>
                        </div>
                    </div>

                    <!-- 댓글 (저장된 업무에서만) -->
                    <div id="taskCommentBox" style="display:none;">
                        <hr>
                        <label>댓글 <span class="badge badge-light" id="taskCommentCnt">0</span></label>
                        <ul class="list-unstyled mb-2" id="taskCommentList"></ul>
                        <div class="input-group">
                            <input type="text" class="form-control" id="taskCommentInput" maxlength="2000" placeholder="댓글을 입력하고 Enter">
                            <div class="input-group-append">
                                <button type="button" class="btn btn-outline-secondary" id="btnTaskComment">등록</button>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-danger mr-auto" id="btnTaskDelete" style="display:none;">삭제</button>
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">닫기</button>
                    <button type="submit" class="btn btn-primary" id="btnTaskSave">저장</button>
                </div>
            </form>
        </div>
    </div>
</div>
