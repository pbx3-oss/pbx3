-- Queue pre-queue greeting help (sail65 preannounce). Safe on live + new.
INSERT OR IGNORE INTO tt_help_core(pkey,displayname,htext) values ('preannounce','Pre-queue greeting','Play this tenant greeting after answer and before the caller joins the queue. Choose **None** to skip it. Create greetings under Greetings.');
UPDATE tt_help_core SET displayname='Pre-queue greeting', htext='Play this tenant greeting after answer and before the caller joins the queue. Choose **None** to skip it. Create greetings under Greetings.' WHERE pkey='preannounce';
