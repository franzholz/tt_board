#
# Table structure for table 'tt_board'
#
CREATE TABLE tt_board (
  author varchar(80) DEFAULT NULL,
  email varchar(80) DEFAULT NULL,
  city varchar(255) DEFAULT NULL,
  subject varchar(256) DEFAULT NULL,
  message text,
  parent int(10) unsigned DEFAULT 0 NOT NULL,
  notify_me tinyint(3) unsigned DEFAULT 0 NOT NULL,
  doublePostCheck int(11) unsigned DEFAULT 0 NOT NULL,
  cr_ip varchar(45) DEFAULT NULL,
  reference varchar(40) DEFAULT NULL,
  slug varchar(2048) DEFAULT NULL,

  KEY subjectCheck (subject(191)),
  KEY parent_select (pid,parent),
  KEY postCheck (doublePostCheck)
);
