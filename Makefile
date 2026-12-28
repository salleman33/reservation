# Git ref (branch or tag) to package, e.g. make archives REF=v3.2.0
REF ?= master

archives: archivezip archivetar 

archivetar:
	git archive $(REF)  --prefix=reservation/  --output=reservation.tar

archivezip:
	git archive $(REF)  --format zip --prefix=reservation/  --output=reservation.zip

 
