-- 0y Pass 2: countrycode help matches Commit → indications.conf writer.
UPDATE tt_help_core SET displayname='Country Code', htext='ITU dial code for this tenant (for example 44). On Commit, the default tenant code sets Asterisk busy, ringback, and congestion tones in indications.conf.' WHERE pkey='countrycode';
