#
# Connection of a site to Qwissit (no TCA: not visible in the backend, not part of a page export).
#
CREATE TABLE tx_qwissit_installation (
	uid int(11) unsigned NOT NULL auto_increment,
	site_identifier varchar(255) DEFAULT '' NOT NULL,
	base varchar(1024) DEFAULT '' NOT NULL,
	addresses text,
	site_key varchar(64) DEFAULT '' NOT NULL,
	secret varchar(255) DEFAULT '' NOT NULL,
	salt varchar(64) DEFAULT '' NOT NULL,
	settings mediumtext,
	catalog mediumtext,
	connected_at int(11) unsigned DEFAULT '0' NOT NULL,
	last_sync int(11) unsigned DEFAULT '0' NOT NULL,
	crdate int(11) unsigned DEFAULT '0' NOT NULL,
	tstamp int(11) unsigned DEFAULT '0' NOT NULL,

	PRIMARY KEY (uid),
	UNIQUE KEY site (site_identifier)
);

#
# Results of the rounds: one row per finished round.
#
CREATE TABLE tx_qwissit_result (
	uid int(11) unsigned NOT NULL auto_increment,
	installation int(11) unsigned DEFAULT '0' NOT NULL,
	source tinyint(3) unsigned DEFAULT '0' NOT NULL,
	attempt_id bigint(20) unsigned DEFAULT '0' NOT NULL,
	activity varchar(64) DEFAULT '' NOT NULL,
	content_uid int(11) unsigned DEFAULT '0' NOT NULL,
	page int(11) unsigned DEFAULT '0' NOT NULL,
	learner char(64) DEFAULT '' NOT NULL,
	fe_user int(11) unsigned DEFAULT '0' NOT NULL,
	set_id int(11) unsigned DEFAULT '0' NOT NULL,
	course_id int(11) unsigned DEFAULT '0' NOT NULL,
	mode varchar(10) DEFAULT '' NOT NULL,
	grade tinyint(3) unsigned DEFAULT '0' NOT NULL,
	correct smallint(5) unsigned DEFAULT '0' NOT NULL,
	total smallint(5) unsigned DEFAULT '0' NOT NULL,
	finished_at int(11) unsigned DEFAULT '0' NOT NULL,
	crdate int(11) unsigned DEFAULT '0' NOT NULL,

	PRIMARY KEY (uid),
	UNIQUE KEY attempt (installation,source,attempt_id),
	KEY activity (installation,activity,learner),
	KEY learner (installation,learner),
	KEY fe_user (fe_user),
	KEY content (content_uid)
);

#
# Which frontend user a pseudonym belongs to (results of the hourly catch-up).
#
CREATE TABLE tx_qwissit_learner (
	uid int(11) unsigned NOT NULL auto_increment,
	installation int(11) unsigned DEFAULT '0' NOT NULL,
	learner char(64) DEFAULT '' NOT NULL,
	fe_user int(11) unsigned DEFAULT '0' NOT NULL,
	crdate int(11) unsigned DEFAULT '0' NOT NULL,

	PRIMARY KEY (uid),
	UNIQUE KEY learner (installation,learner),
	KEY fe_user (fe_user)
);

#
# Own sets (stage 2): set → courses → questions → answers, records with TCA in a folder of the page tree.
# Translations are records of the site languages (sys_language_uid, l10n_parent); level, right answers, order and
# picture always come from the original.
#
CREATE TABLE tx_qwissit_set (
	title varchar(190) DEFAULT '' NOT NULL,
	slug varchar(64) DEFAULT '' NOT NULL,
	color varchar(7) DEFAULT '#2E9A7F' NOT NULL,
	learning_page tinyint(1) unsigned DEFAULT '0' NOT NULL,
	courses int(11) unsigned DEFAULT '0' NOT NULL,

	KEY slug (slug)
);

CREATE TABLE tx_qwissit_course (
	parentid int(11) unsigned DEFAULT '0' NOT NULL,
	title varchar(190) DEFAULT '' NOT NULL,
	questions int(11) unsigned DEFAULT '0' NOT NULL,
	content int(11) unsigned DEFAULT '0' NOT NULL,

	KEY parent (parentid)
);

# Content elements of the learning page of a course of an own set (inline in the course, like EXT:news).
CREATE TABLE tt_content (
	tx_qwissit_course int(11) unsigned DEFAULT '0' NOT NULL,

	KEY tx_qwissit_course (tx_qwissit_course)
);

CREATE TABLE tx_qwissit_question (
	parentid int(11) unsigned DEFAULT '0' NOT NULL,
	level varchar(10) DEFAULT 'easy' NOT NULL,
	question text,
	answers int(11) unsigned DEFAULT '0' NOT NULL,
	explanation mediumtext,
	image int(11) unsigned DEFAULT '0' NOT NULL,
	image_alt varchar(255) DEFAULT '' NOT NULL,
	incomplete tinyint(1) unsigned DEFAULT '0' NOT NULL,

	KEY parent (parentid,level)
);

CREATE TABLE tx_qwissit_answer (
	parentid int(11) unsigned DEFAULT '0' NOT NULL,
	text text,
	correct tinyint(1) unsigned DEFAULT '0' NOT NULL,

	KEY parent (parentid)
);

#
# Rounds of own sets (no TCA): the same states as the rounds of the Qwissit server. Times are timestamps.
#
CREATE TABLE tx_qwissit_round (
	uid int(11) unsigned NOT NULL auto_increment,
	installation int(11) unsigned DEFAULT '0' NOT NULL,
	token_hash char(64) DEFAULT NULL,
	token_expires int(11) unsigned DEFAULT '0' NOT NULL,
	activity varchar(64) DEFAULT '' NOT NULL,
	content_uid int(11) unsigned DEFAULT '0' NOT NULL,
	learner char(64) DEFAULT '' NOT NULL,
	fe_user int(11) unsigned DEFAULT '0' NOT NULL,
	set_id int(11) unsigned DEFAULT '0' NOT NULL,
	language int(11) DEFAULT '0' NOT NULL,
	course_id int(11) unsigned DEFAULT '0' NOT NULL,
	mode varchar(10) DEFAULT '' NOT NULL,
	level varchar(10) DEFAULT '' NOT NULL,
	state mediumtext,
	state_version int(11) unsigned DEFAULT '0' NOT NULL,
	total smallint(5) unsigned DEFAULT '0' NOT NULL,
	correct_first smallint(5) unsigned DEFAULT '0' NOT NULL,
	grade tinyint(3) unsigned DEFAULT '0' NOT NULL,
	time_limit_s int(11) unsigned DEFAULT '0' NOT NULL,
	started_at int(11) unsigned DEFAULT '0' NOT NULL,
	answered_at int(11) unsigned DEFAULT '0' NOT NULL,
	deadline_at int(11) unsigned DEFAULT '0' NOT NULL,
	paused_at int(11) unsigned DEFAULT '0' NOT NULL,
	pausable tinyint(1) unsigned DEFAULT '0' NOT NULL,
	review_mode varchar(10) DEFAULT 'all' NOT NULL,
	preview tinyint(1) unsigned DEFAULT '0' NOT NULL,
	status varchar(10) DEFAULT 'launched' NOT NULL,
	created_at int(11) unsigned DEFAULT '0' NOT NULL,
	finished_at int(11) unsigned DEFAULT '0' NOT NULL,

	PRIMARY KEY (uid),
	KEY token (token_hash),
	KEY activity (installation,activity,learner,status),
	KEY expire (status,deadline_at),
	KEY learner (learner)
);

#
# What a person knows per question of an own set: the first answer ever and the last one.
#
CREATE TABLE tx_qwissit_progress (
	uid int(11) unsigned NOT NULL auto_increment,
	learner char(64) DEFAULT '' NOT NULL,
	question int(11) unsigned DEFAULT '0' NOT NULL,
	first_correct tinyint(1) unsigned DEFAULT '0' NOT NULL,
	last_correct tinyint(1) unsigned DEFAULT '0' NOT NULL,
	answer_count int(11) unsigned DEFAULT '0' NOT NULL,
	last_answered int(11) unsigned DEFAULT '0' NOT NULL,

	PRIMARY KEY (uid),
	UNIQUE KEY learner_question (learner,question),
	KEY question (question)
);
