-- @description OIDC 회원 연결 테이블과 관리자 설정 컬럼 추가

-- @if-table-missing {{oidc_identity_table}}
CREATE TABLE IF NOT EXISTS `{{oidc_identity_table}}` (
  `identity_id` bigint unsigned NOT NULL auto_increment,
  `issuer` varbinary(255) NOT NULL,
  `subject` varbinary(255) NOT NULL,
  `mb_no` int(11) NOT NULL,
  `linked_at` datetime NOT NULL,
  PRIMARY KEY (`identity_id`),
  UNIQUE KEY `issuer_subject` (`issuer`, `subject`),
  UNIQUE KEY `issuer_member` (`issuer`, `mb_no`),
  KEY `member` (`mb_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- @if-column-missing {{config_table}} cf_oidc_settings
ALTER TABLE `{{config_table}}` ADD `cf_oidc_settings` text NULL;
