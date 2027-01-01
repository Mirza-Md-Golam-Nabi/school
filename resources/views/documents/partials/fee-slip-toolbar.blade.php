{{--
    The slip page's buttons. Print opens the device's print screen even in an
    installed app, which has no browser menu to print from.

    @var string $pdfUrl
    @var string $fileName
    @var string $backUrl
--}}
<div class="toolbar">
    <a href="{{ $backUrl }}" id="slip-back">Back</a>
    <button type="button" class="primary" id="slip-print">Print</button>
    <button type="button" id="slip-share" hidden>Share</button>
    <a href="{{ $pdfUrl }}" download="{{ $fileName }}">Download</a>
    <p id="slip-message" role="status" hidden></p>
</div>

<script>
    (function () {
        const pdfUrl = @js($pdfUrl);
        const fileName = @js($fileName);
        const shareButton = document.getElementById('slip-share');
        const message = document.getElementById('slip-message');

        const showMessage = function (text) {
            message.textContent = text;
            message.hidden = false;
        };

        const fitToScreen = function () {
            const sheetWidth = 148 / 25.4 * 96;
            const fit = Math.min(1, (document.documentElement.clientWidth - 16) / sheetWidth);
            document.documentElement.style.setProperty('--fit', fit);
        };

        fitToScreen();
        window.addEventListener('resize', fitToScreen);

        document.getElementById('slip-print').addEventListener('click', function () {
            window.print();
        });

        // Opened in a tab of its own: close it. Otherwise go back, or to the panel's home.
        document.getElementById('slip-back').addEventListener('click', function (event) {
            event.preventDefault();

            if (history.length > 1) {
                history.back();

                return;
            }

            window.close();
            setTimeout(function () { location.href = event.target.href; }, 200);
        });

        const canShareFiles = navigator.canShare
            && navigator.canShare({ files: [new File([''], 'slip.pdf', { type: 'application/pdf' })] });

        if (! canShareFiles) {
            return;
        }

        // Fetched ahead: the share sheet only opens right after a tap, not after a slow download.
        let pdfFile = null;

        const loadPdf = async function () {
            const response = await fetch(pdfUrl, { credentials: 'same-origin' });

            if (! response.ok) {
                throw new Error('PDF not available');
            }

            pdfFile ??= new File([await response.blob()], fileName, { type: 'application/pdf' });
        };

        shareButton.hidden = false;
        loadPdf().catch(function () {});

        shareButton.addEventListener('click', async function () {
            message.hidden = true;

            try {
                if (! pdfFile) {
                    showMessage('স্লিপ তৈরি হচ্ছে, একটু অপেক্ষা করুন...');
                    await loadPdf();
                    message.hidden = true;
                }
            } catch (error) {
                showMessage('স্লিপ আনা যায়নি। ইন্টারনেট সংযোগ দেখে আবার চেষ্টা করুন।');

                return;
            }

            try {
                await navigator.share({ files: [pdfFile], title: fileName });
            } catch (error) {
                if (error.name !== 'AbortError') {
                    showMessage('স্লিপ তৈরি হয়েছে, আবার Share চাপুন।');
                }
            }
        });
    })();
</script>
