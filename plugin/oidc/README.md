# OIDC SSO

기존 그누보드 회원이 외부 계정을 직접 연결하면 이후 **SSO 로그인**을 사용할 수 있습니다. 그누보드의 회원 등급, 관리자 권한, 게시판 권한은 연결된 회원에서 가져옵니다. 연결 키는 OIDC의 `iss`와 `sub`입니다. 로컬 개발환경은 OIDC 공급자로 Keycloak을 사용합니다.

## 로컬에서 사용하기

```bash
docker compose up -d --build --wait
```

1. 기존 그누보드 설치에서는 최고관리자로 접속해 [관리자 → DB 업그레이드](http://127.0.0.1:8080/adm/dbupgrade.php)에서 `20261203_002_oidc_settings`를 실행합니다. 선행 마이그레이션이 남아 있으면 관리자 화면에서 순차 적용합니다. 신규 설치에는 OIDC 회원 연결 테이블과 설정 컬럼이 포함됩니다.
2. [Keycloak 관리 콘솔](http://127.0.0.1:8081/admin/)에 로그인합니다. 최초 관리자의 기본값은 `admin` / `gnuboard-dev-admin`입니다. `gnuboard-dev` realm의 **Users**에 테스트 사용자를 추가한 뒤 **Credentials**에서 비밀번호를 설정하고 직접 로그인을 시험할 경우 **Temporary**를 끕니다.
3. [관리자 → 기본환경설정 → SNS → OIDC](http://127.0.0.1:8080/adm/config_form.php#anc_cf_oidc)에서 아래 값을 입력하고 **OIDC 설정 저장**을 누릅니다.
4. 기존 그누보드 회원으로 로그인합니다. **정보수정** 하단의 **SSO 계정 관리**를 누르거나 [계정 관리 화면](http://127.0.0.1:8080/plugin/oidc/account.php)을 엽니다. 그누보드 비밀번호를 입력해 **계정 연결**을 누르고, 방금 생성한 Keycloak 사용자로 로그인합니다.
5. 그누보드에서 로그아웃한 뒤 [로그인 화면](http://127.0.0.1:8080/bbs/login.php)에서 **SSO 로그인**을 누릅니다. Keycloak에 이미 로그인한 브라우저에서는 같은 세션으로 SSO가 동작합니다. OIDC로 로그인한 뒤 그누보드에서 로그아웃하면 그누보드 세션을 종료하고 Keycloak 로그아웃 확인 화면으로 이동합니다.

| OIDC 설정 항목 | 기본 Compose 개발환경에서 입력할 값 |
|---|---|
| 발급자 URL | `http://127.0.0.1:8081/realms/gnuboard-dev` |
| 클라이언트 ID | `gnuboard` |
| 클라이언트 시크릿 | Keycloak의 **Clients → gnuboard → Credentials → Client secret** |
| 콜백 URL | `http://127.0.0.1:8080/plugin/oidc/callback.php` |
| 로그아웃 후 복귀 URL | `http://127.0.0.1:8080/` |
| Discovery URL | `http://keycloak:8080/realms/gnuboard-dev/.well-known/openid-configuration` |

계정 관리 화면에서 비밀번호를 다시 확인해 연결을 해제할 수 있습니다. 연결을 해제하면 해당 연결로 발급된 그누보드 로그인은 다음 요청에서 종료됩니다. Keycloak에서 사용자를 차단했거나 Keycloak 쪽에서 먼저 로그아웃한 경우에는 기존 그누보드 세션이 자체 만료 정책을 따릅니다.

개발 realm에는 테스트 사용자가 포함되어 있지 않습니다. realm을 한 번 가져오면 이후 시작할 때 DB에 저장된 설정을 사용합니다. 웹 포트를 변경했다면 그누보드와 Keycloak 양쪽에 콜백 URL과 로그아웃 후 복귀 URL의 새 포트를 반영하세요. Keycloak 호스트 포트를 바꾸면 그누보드의 발급자 URL도 수정합니다.

## 사내 Keycloak에 연결하기

1. PHP 8.0 이상과 cURL·OpenSSL 확장이 필요합니다. Compose 밖에서 배포하는 경우 `composer install --working-dir=plugin/oidc --no-dev --prefer-dist`로 의존성을 설치합니다.
2. `plugin/oidc`, `extend/oidc.extend.php`, 공통 로그인·로그아웃 변경 및 마이그레이션을 함께 배포합니다. 관리자 DB 업그레이드에서 마이그레이션을 적용합니다.
3. Keycloak realm에서 **OpenID Connect** 클라이언트를 만들고 **Client authentication**과 **Standard flow**를 켭니다. **Direct access grants**, **Implicit flow**, **Service accounts**를 끈 상태로 사용합니다. PKCE는 `S256`, ID 토큰 서명 알고리즘은 `RS256`을 선택합니다. **Valid redirect URIs**에 콜백 URL을, **Valid post logout redirect URIs**에 로그아웃 후 복귀 URL을 각각 정확히 등록합니다.
4. 최고관리자로 로그인해 **관리자 → 기본환경설정 → SNS → OIDC**에서 발급자 URL, 클라이언트 ID, 시크릿과 콜백 URL을 입력하고 **OIDC 설정 저장**을 누릅니다. 시크릿은 설치 토큰 키로 암호화되어 DB에 저장되고 화면에는 다시 표시되지 않습니다. DB 복구에 대비해 `data/dbconfig.php`의 설치 토큰 키도 함께 보관합니다.

OIDC 설정을 저장하면 로그인 버튼이 표시됩니다. **OIDC 사용 중지**는 저장된 값을 유지하면서 로그인을 중지합니다. 일반 배포는 HTTPS를 사용합니다. PHP에서 별도 내부 주소로 공급자에 접속하는 경우에만 Discovery URL을 입력합니다.

로그인에는 Authorization Code Flow와 PKCE `S256`을 사용합니다. 서버가 Discovery의 발급자와 ID 토큰의 서명·발급자·대상·만료·nonce를 검증하고, 각 인증 요청은 PHP 세션에 묶어 한 번만 처리합니다. 기존 회원이 계정 연결 화면에서 로컬 비밀번호를 다시 확인하는 절차를 거칩니다. [OpenID Connect Core](https://openid.net/specs/openid-connect-core-1_0.html) · [Keycloak 관리 가이드](https://www.keycloak.org/docs/latest/server_admin/index.html) · [RP-Initiated Logout](https://openid.net/specs/openid-connect-rpinitiated-1_0.html)

## 표시 이름과 로고

**관리자 → 기본환경설정 → SNS → OIDC**에서 **표시 이름**과 **로고 URL**을 저장합니다. 예를 들어 표시 이름을 `사내 통합인증`으로 지정하면 메인과 로그인 페이지에 **사내 통합인증 로그인**, 회원 정보수정에 **사내 통합인증 계정 관리**가 표시됩니다. 로고 URL은 사이트 내 이미지 경로 또는 HTTPS 이미지 주소를 사용합니다. 두 항목을 비워 두면 `SSO`와 기본 열쇠 아이콘을 표시합니다.

Keycloak에서 보여주는 인증 페이지는 Keycloak 관리 콘솔의 **Realm settings → Themes → Login theme**에서 설정합니다. 배포한 테마에 회사 로고와 제목을 지정할 수 있습니다. [Keycloak 로그인 테마](https://www.keycloak.org/ui-customization/themes)

## 회귀 테스트

```bash
docker compose exec -T web php tests/oidc.php
```

서명 키, 잘못된 ID 토큰 클레임, 로그인 후 복귀 URL 검증을 확인합니다.
