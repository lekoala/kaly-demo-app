-- Created once, when the PostgreSQL volume is initialised.
-- The test suite also creates this database if it is missing, so a plain
-- `createdb` workflow works outside Docker too.
CREATE DATABASE kaly_demo_app_test;
