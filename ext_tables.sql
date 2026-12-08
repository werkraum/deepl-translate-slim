#
# Translation memory: one translated segment per source text and DeepL parameters
#
CREATE TABLE tx_deepl_segment (
	uid int(11) unsigned NOT NULL auto_increment,
	hash char(40) DEFAULT '' NOT NULL,
	source_lang varchar(35) DEFAULT '' NOT NULL,
	target_lang varchar(35) DEFAULT '' NOT NULL,
	source_text mediumtext,
	translation mediumtext,
	characters int(11) unsigned DEFAULT '0' NOT NULL,
	crdate int(11) unsigned DEFAULT '0' NOT NULL,
	last_used int(11) unsigned DEFAULT '0' NOT NULL,
	hits int(11) unsigned DEFAULT '0' NOT NULL,

	PRIMARY KEY (uid),
	UNIQUE KEY hash (hash)
);

#
# Translation memory: which segments a page uses in a target language
#
CREATE TABLE tx_deepl_segment_usage (
	uid int(11) unsigned NOT NULL auto_increment,
	page_uid int(11) unsigned DEFAULT '0' NOT NULL,
	content_uid int(11) unsigned DEFAULT '0' NOT NULL,
	target_lang varchar(35) DEFAULT '' NOT NULL,
	hash char(40) DEFAULT '' NOT NULL,

	PRIMARY KEY (uid),
	KEY page (page_uid,target_lang),
	KEY hash (hash)
);
