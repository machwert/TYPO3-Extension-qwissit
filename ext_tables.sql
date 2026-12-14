#
# Connection of a site to Qwissit (no TCA: not visible in the backend, not part of a page export).
#
CREATE TABLE tx_qwissit_installation (
	uid int(11) unsigned NOT NULL auto_increment,
	site_identifier varchar(255) DEFAULT '' NOT NULL,
	base varchar(1024) DEFAULT '' NOT NULL,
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
