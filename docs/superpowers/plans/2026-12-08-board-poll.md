# 게시판 투표 구현 계획

**Goal:** 게시글에 투표를 붙이고, 글 보기 화면에서 투표·결과 확인을 할 수 있게 한다.

**Spec:** `docs/superpowers/specs/2026-12-08-board-poll-design.md`

**Architecture:** 판정은 DB 없는 `PollPolicy`, 저장·잠금은 `PollModel`, 흐름은 기존 `BoardController`. 투표 영역은 `tpl/pc/board/inc/poll.php` 하나로 그리고, ajax 응답에도 같은 템플릿의 HTML 을 돌려준다.

**실행 방식:** 이 세션에서 직접 구현 + 마지막에 자체 점검.

## Global Constraints
- PHP 7.4 문법, 주석·문구 한국어, 출력은 `C::h()`, POST 는 `checkPost()`
- 후보 2~10개, 각 1~100자. 무기명 기본. 무기명이면 이름을 조회·전송하지 않는다
- 테이블이 없는 서버에서도 게시판이 지금처럼 동작해야 한다 (`PollModel::isReady()`)

## Review Focus
1. 무기명 투표의 응답·HTML 에 다른 사람 이름·번호가 섞이지 않는다 (PollPolicyTest)
2. 수정 창을 연 사이 투표가 시작되면 후보가 바뀌지 않는다
3. 단일 선택에 두 개를 보내거나 다른 투표의 후보 번호를 보내면 거절 (PollPolicyTest)
4. 볼 수 없는 게시판·삭제된 글의 투표 요청은 거절
5. 이미 지난 마감 일시가 저장된 글의 본문 수정이 막히지 않는다 (PollPolicyTest)

## Tasks
- [ ] 1. `sql/schema.sql` 테이블 3개 + README 안내
- [ ] 2. `app/board/PollPolicy.php` + `tests/board/PollPolicyTest.php` (테스트 먼저)
  - `parseInput(array $aRaw, ?string $dtOldEnd, string $dtNow): array{msg, items, emMulti, emAnonymous, dtEnd}`
  - `parseEnd(string $cDate, string $cTime, ?string $dtOldEnd, string $dtNow): array{msg, dtEnd}`
  - `isClosed(array $aPoll, string $dtNow): bool`
  - `isSame(array $aPoll, array $aItemNames, array $aNew): bool`
  - `checkChoice(array $aPoll, array $aValidIdx, array $aChosen): string`
  - `summarize(array $aPoll, array $aItems, array $aVotes, int $nMyIdx): array{items, nVoterCnt}`
- [ ] 3. `app/board/PollModel.php` : `isReady, getByPost, getItems, getVotes, savePoll, saveEnd, vote, close, getPostIdxWithPoll`
- [ ] 4. 컨트롤러·화면 : write(투표 칸) / writeProc / view / pollVoteProc / pollCloseProc / 목록 표시
- [ ] 5. 전체 테스트, 템플릿 렌더링, JS 문법 확인
