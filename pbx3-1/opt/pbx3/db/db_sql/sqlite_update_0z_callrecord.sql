-- 0z MixMonitor-only: canonical callrecord_1 tokens + help. Safe on live + new.
UPDATE cluster SET callrecord_1 = 'Inbound' WHERE callrecord_1 = 'In';
UPDATE cluster SET callrecord_1 = 'Outbound' WHERE callrecord_1 = 'Out';
UPDATE cluster SET callrecord_1 = 'Both' WHERE callrecord_1 IN ('OTR', 'OTRR');
INSERT OR IGNORE INTO tt_help_core(pkey,displayname,htext) values ('callrecord_1','Call Recording Default','Tenant default for MixMonitor call recording: None, Inbound, Outbound, or Both. Extensions and queues can override this with their own recording setting.');
UPDATE tt_help_core SET displayname='Call Recording Default', htext='Tenant default for MixMonitor call recording: None, Inbound, Outbound, or Both. Extensions and queues can override this with their own recording setting.' WHERE pkey='callrecord_1';
INSERT OR IGNORE INTO tt_help_core(pkey,displayname,htext) values ('devicerec','RecOpts','Recording options for this extension or queue. default uses the tenant Call recording default. None does not record. Inbound, Outbound, and Both record those directions. The list of available options varies by object. Trunks and inbound routes do not use this setting.');
UPDATE tt_help_core SET displayname='RecOpts', htext='Recording options for this extension or queue. default uses the tenant Call recording default. None does not record. Inbound, Outbound, and Both record those directions. The list of available options varies by object. Trunks and inbound routes do not use this setting.' WHERE pkey='devicerec';
