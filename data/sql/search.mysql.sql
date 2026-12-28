CREATE TABLE `#__search` (
  `component` VARCHAR(50) NOT NULL DEFAULT '',
  `term` VARCHAR(255) NOT NULL DEFAULT '',
  `hits` INT UNSIGNED NOT NULL DEFAULT '1',
  PRIMARY KEY (`component`, `term`)
);
