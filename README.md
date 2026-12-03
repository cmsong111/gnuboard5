# 그누보드5

그누보드5는 PHP와 MySQL 또는 MariaDB 기반의 오픈소스 CMS입니다. 게시판과 회원 관리 기능을 제공하며 쇼핑몰 솔루션 영카트를 포함합니다.

현재 소스 코드의 버전은 [`version.php`](version.php)에서 확인할 수 있습니다.

## 요구사항

- PHP 7.0 이상 (PHP 8.3 이상 권장)
- MySQL 5.0 이상 또는 이와 호환되는 MariaDB
- Linux 호환 운영체제

### PHP 확장

| 구분 | 확장 | 용도 |
|---|---|---|
| 필수 | mysqli | DB 연결 |
| 필수 | JSON | 설치, 관리자 화면, 외부 연동 응답 처리 |
| 필수 | iconv | 회원가입, 문자 발송 등의 문자열 인코딩 변환 |
| 필수 | GD | 자동등록방지 문자(기본 캡차), 썸네일 |
| 권장 | mbstring | 다국어 문자열 처리, 메일, 문자 발송 |
| 권장 | OpenSSL | 보안 통신, 소셜 로그인, KCP REST API, 현금영수증 |
| 권장 | cURL | 결제(PG) 연동, 소셜 로그인, reCAPTCHA 등 외부 API |
| 선택 | SOAP | 영카트 KCP 모바일 결제 |
| 선택 | zip | 회원 목록 엑셀 내보내기, 엑셀 파일 업로드 |
| 선택 | exif | 사진 썸네일의 회전 방향 보정 |
| 선택 | SimpleXML | 영카트 구글 쇼핑 상품 피드 |

> SIR에서 제작한 그누보드5와 호환 프로그램은 Linux에서 개발하고 테스트했습니다. 다른 운영체제에서의 동작은 보장하지 않습니다.

5.6.44 이하 버전은 PHP 5.2.17 이상에서 동작합니다. 5.6.45부터는 PHP 7.0 이상이 필요합니다.

## Docker 개발환경

Docker와 Docker Compose가 실행 중인 상태에서 저장소 루트에서 다음 명령을 실행합니다.
VS Code에서 Dev Containers 확장을 사용한다면 **Dev Containers: Reopen in Container**로 같은 환경을 열 수 있습니다.

```bash
docker compose up -d --build
```

| 서비스 | 이미지 | 접속 |
|---|---|---|
| 그누보드5 | `php:8.5-apache-trixie` 기반 | [http://127.0.0.1:8080](http://127.0.0.1:8080) |
| MariaDB | `mariadb:11.8` | 호스트의 `127.0.0.1:3306`, Compose 내부의 `db:3306` |
| Mailpit | `axllent/mailpit:v1.34.1` | [http://127.0.0.1:8025](http://127.0.0.1:8025), Compose 내부 SMTP `mailpit:1025` |

PHP 이미지에는 DB 연결용 `mysqli`, 캡차와 썸네일용 GD, 이미지 회전 보정용 `exif`, 엑셀 처리용 `zip`, 일부 영카트 연동용 `soap`을 추가합니다. `mbstring`, OpenSSL, cURL, SimpleXML은 기본 이미지에 포함됩니다.

처음 접속하면 **그누보드5 설치하기**를 누릅니다. DB 호스트는 `db`, 사용자·비밀번호·DB 이름은 각각 `gnuboard`를 입력하고 최고관리자 계정을 설정합니다. 앱의 SMTP와 메일 링크에 사용할 사이트 주소는 자동으로 설정됩니다. 설치 후 비밀번호 찾기 메일 등을 보내 Mailpit에서 확인할 수 있습니다.

호스트 포트가 이미 사용 중이면 저장소 루트의 `.env`에 `GNUBOARD_WEB_PORT=8082`, `GNUBOARD_DB_PORT=3307`, `GNUBOARD_MAILPIT_PORT=8026`처럼 필요한 값만 지정한 뒤 다시 실행합니다.

소스 수정은 컨테이너에 바로 반영됩니다. 설치 설정과 업로드 파일은 `gnuboard-data` 볼륨에, DB는 `db-data` 볼륨에 저장됩니다. `docker compose down`으로 종료해도 두 볼륨은 유지됩니다.
PHP 8.5 계열의 최신 패치로 갱신하려면 `docker compose build --pull web`과 `docker compose up -d`를 차례대로 실행합니다.

개발용 PHP의 업로드 한도는 파일당 100MB, 요청당 210MB입니다. 일반 회원의 파일당 한도는 게시판 설정도 적용하므로, 100MB를 허용할 게시판의 **파일 업로드 용량**에 `104857600` 바이트를 입력합니다.

### S3 및 Keycloak 개발 서비스

첨부파일 및 OIDC 개발 서비스를 따로 시작하려면 Compose 서비스 이름을 지정합니다.

```bash
docker compose up -d --wait s3 keycloak
```

| Compose 서비스 | 서비스 | 호스트에서 접속 | Compose 내부 주소 |
|---|---|---|---|
| `s3` | SeaweedFS 4.56 S3 API | http://127.0.0.1:8333 | `http://s3:8333` |
| `s3` | SeaweedFS 파일 관리 | [버킷 목록](http://127.0.0.1:12535/object-store/buckets) | `http://s3:12535` |
| `keycloak` | Keycloak 26.8.2 | [관리 콘솔](http://127.0.0.1:8081/admin/) | `http://keycloak:8080` |

- **S3**는 `gnuboard-dev` 버킷을 생성합니다. 기본 액세스 키는 `gnuboard-dev`, 비밀 키는 `gnuboard-dev-secret`입니다. SDK에는 SigV4와 경로 방식 주소 지정(path-style)을 설정합니다. 브라우저에서 사용할 서명 URL에는 호스트의 S3 주소를 사용합니다. 기본 브라우저 허용 출처는 그누보드 접속 주소입니다.
- **SeaweedFS 파일 관리**는 읽기 전용 계정 `viewer`와 비밀번호 `gnuboard-dev-s3-viewer`로 로그인합니다. **Object Store → Buckets → gnuboard-dev**에서 `g5_attachments` 폴더를 찾을 수 있습니다. 관리 작업은 `admin` / `gnuboard-dev-s3-admin` 계정을 사용합니다. 포트와 비밀번호는 `.env`의 `GNUBOARD_S3_ADMIN_PORT`, `GNUBOARD_S3_VIEWER_PASSWORD`, `GNUBOARD_S3_ADMIN_PASSWORD`로 지정합니다.
- **Keycloak** 최초 관리자 계정은 `admin`, 비밀번호는 `gnuboard-dev-admin`입니다. 개발용 `gnuboard-dev` realm과 `gnuboard` 클라이언트를 처음 시작할 때 가져옵니다. [Keycloak SSO 설정과 사용법](plugin/oidc/README.md)을 참고하세요.
- 포트는 `.env`의 `GNUBOARD_S3_PORT`, `GNUBOARD_KEYCLOAK_PORT`로 지정합니다. 기본 버킷과 개발 자격 증명은 `GNUBOARD_S3_BUCKET`, `GNUBOARD_S3_ACCESS_KEY`, `GNUBOARD_S3_SECRET_KEY`, `GNUBOARD_KEYCLOAK_ADMIN`, `GNUBOARD_KEYCLOAK_PASSWORD`로 지정합니다. Keycloak 관리자 초기값은 새 데이터 볼륨의 첫 실행에 적용됩니다. 그누보드에서 사용할 OIDC 클라이언트 정보는 **기본환경설정 → SNS → OIDC**에서 등록합니다.

두 서비스 모두 로컬 개발용입니다. 객체는 `s3-data`에, Keycloak의 개발용 DB와 realm 설정은 `keycloak-data`에 보관합니다.

### 게시판 첨부파일 S3 연동

이 개발환경의 모든 게시판에서 새 첨부파일을 S3에 저장합니다. 개발 이미지에 PHP용 AWS SDK가 포함되며, 웹 서비스 시작 시 S3 상태를 확인합니다.

```bash
docker compose up -d --build web
```

새 첨부파일은 PHP의 기존 업로드 제한과 이미지 검사를 거쳐 비공개 버킷에 저장됩니다. 다운로드는 그누보드 권한 확인 후 5분 서명 URL로 연결됩니다. 기본·갤러리 게시판의 글 상세 화면에서는 첨부 이미지를 기본 이미지 영역에 보여 주고, 하단 첨부파일 목록에도 다운로드 링크를 표시합니다. 로컬에 있는 기존 첨부와 에디터 이미지는 현재 저장 경로를 이용합니다. 운영 설정과 전환 범위는 [S3 플러그인 안내](plugin/board-s3/README.md)를 확인하십시오.

## 설치

### 1. 내려받기

다음 중 한 가지 방법으로 소스를 준비합니다.

- **GitHub Releases:** [Releases](https://github.com/gnuboard/gnuboard5/releases)에서 원하는 버전의 `gnuboard{버전}.zip` 또는 `gnuboard{버전}.tar.gz`를 내려받습니다. 압축을 풀면 상위 폴더 없이 바로 파일이 나옵니다.
  - 자동으로 생성되는 `Source code (zip)`, `Source code (tar.gz)`는 상위 폴더가 포함되어 있습니다.
  - `*.patch.zip`은 기존 설치본 업데이트용이므로 신규 설치에는 사용하지 않습니다.
- **SIR:** [그누보드5 다운로드](https://sir.kr/boards/g5_pds)에서 원하는 버전의 배포본을 내려받습니다.
- **Git:** Git을 사용할 수 있는 서버에서는 저장소를 복제합니다.

  ```bash
  git clone https://github.com/gnuboard/gnuboard5.git
  ```

내려받은 파일을 웹 서버의 서비스 경로에 배치합니다. 압축파일은 풀어서 FTP, SFTP 등으로 업로드합니다.

### 2. 설치 진행

1. 브라우저에서 소스를 배치한 주소로 접속해 설치 화면을 엽니다.
2. `data` 디렉터리를 만들라는 안내가 나오면, `config.php`가 있는 디렉터리에 `data`를 만들고 웹 서버가 쓸 수 있도록 권한을 설정합니다. 공식 매뉴얼은 `707` 권한을 예시로 사용합니다.
3. 서버 환경 점검 결과와 라이선스를 확인하고 설치를 계속합니다.
4. MySQL 또는 MariaDB 접속 정보와 최고관리자 정보를 입력합니다.
5. 설치가 끝나면 최고관리자 계정으로 로그인합니다.
6. `config.php`의 `G5_DOMAIN`에 사이트의 실제 주소를 입력합니다(예: `https://www.example.com`, 하위 경로에 설치했다면 경로까지 포함). 비어 있으면 비밀번호 찾기와 메일 인증 같은 보안 메일이 발송되지 않습니다. 자세한 내용은 [보안 업데이트 안내](docs/security-release-draft.md)를 확인하십시오.

> 기존 사이트에 다시 설치하면 데이터가 삭제될 수 있습니다. 진행하기 전에 파일과 데이터베이스를 백업하십시오.

## 업데이트

1. 파일과 데이터베이스를 백업합니다.
2. 새 버전의 파일을 덮어씁니다. 바로 이전 버전을 사용 중이면 해당 릴리스의 `*.patch.zip`을 적용할 수 있습니다. `data` 디렉터리와 DB 설정 파일은 보존합니다.
3. 건너뛴 버전을 포함해 각 버전의 안내 문서(`docs/release-<버전>.md` 또는 [GitHub Releases](https://github.com/gnuboard/gnuboard5/releases))에서 삭제 대상 파일과 필요한 조치를 확인합니다.
4. DB 변경이 포함된 버전이면 관리자 메뉴 **환경설정 → DB업그레이드**에서 변경 내용을 확인하고 실행합니다.

## 문서와 지원

- [그누보드5 공식 페이지](https://sir.kr/main/g5/)
- [그누보드5 공식 매뉴얼](https://sir.kr/manuals/g5/1)
- [그누보드5 Q&A](https://sir.kr/questions?s_tag=%EA%B7%B8%EB%88%84%EB%B3%B4%EB%93%9C5)
- 버전별 변경·업데이트 안내: [`docs/`](docs/)의 `release-<버전>.md`, [GitHub Releases](https://github.com/gnuboard/gnuboard5/releases)
- 개발자용 DB 마이그레이션 규칙: [데이터베이스 마이그레이션 문서](docs/database-migrations.md)
- 보안 취약점 신고: [`SECURITY.md`](SECURITY.md)

## 라이선스

라이선스 전문과 적용 조건은 [`LICENSE.txt`](LICENSE.txt)를 확인하십시오.
