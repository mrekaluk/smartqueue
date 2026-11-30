-- HOSxP mock (dev/test only): the subset of HOSxP tables/columns SmartQueue reads.
-- Column names and types follow HOSxP's ovst / patient tables. Never run this on a real HOSxP database.
CREATE TABLE IF NOT EXISTS patient (
  hn        VARCHAR(9)   NOT NULL,
  pname     VARCHAR(25)  NULL,
  fname     VARCHAR(100) NULL,
  lname     VARCHAR(100) NULL,
  birthday  DATE         NULL,
  sex       CHAR(1)      NULL,
  cid       VARCHAR(13)  NULL,
  PRIMARY KEY (hn)
) DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ovst (
  vn        VARCHAR(13)  NOT NULL,
  hn        VARCHAR(9)   NOT NULL,
  vstdate   DATE         NOT NULL,
  vsttime   TIME         NULL,
  main_dep  VARCHAR(3)   NULL,
  cur_dep   VARCHAR(3)   NULL,
  spclty    VARCHAR(2)   NULL,
  pttype    VARCHAR(2)   NULL,
  oqueue    INT          NULL,
  PRIMARY KEY (vn),
  KEY ix_ovst_hn_date (hn, vstdate),
  KEY ix_ovst_date (vstdate)
) DEFAULT CHARSET=utf8mb4;
