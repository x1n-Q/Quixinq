/* assets/quiz.js */
/* QuiXinq Student Anti-Cheat and Quiz Player Engine */

(function () {
    function onReady(callback) {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', callback);
        } else {
            callback();
        }
    }

    onReady(function () {
        var isQuizActive = false;
        var timerInterval = null;
        var heartbeatInterval = null;
        var currentTimerVal = 0;
        var selectedChoiceId = null;
        var pendingChoiceId = null;
        var lastViolationTime = 0;
        var antiCheatEnabled = false;
        var fullscreenSupported = supportsFullscreen();
        var compatibleMode = !fullscreenSupported;

        var startOverlay = document.getElementById('start-overlay');
        var startBtn = document.getElementById('start-btn');
        var quizArea = document.getElementById('quiz-area');
        var questionText = document.getElementById('question-text');
        var choicesContainer = document.getElementById('choices-container');
        var timerDisplay = document.getElementById('timer-display');
        var progressText = document.getElementById('progress-text');
        var violationCountDisplay = document.getElementById('violation-count');
        var nextBtn = document.getElementById('next-btn');

        if (startBtn) {
            startBtn.onclick = function () {
                startBtn.disabled = true;
                startBtn.innerText = 'Starting...';

                tryEnterFullscreen(function (didEnterFullscreen) {
                    compatibleMode = !didEnterFullscreen;
                    startQuizSession();
                });
            };

            if (!fullscreenSupported) {
                startBtn.innerText = 'Begin Secure Quiz';
            }
        }

        function supportsFullscreen() {
            var docEl = document.documentElement;
            return !!(
                docEl.requestFullscreen ||
                docEl.mozRequestFullScreen ||
                docEl.webkitRequestFullscreen ||
                docEl.msRequestFullscreen
            );
        }

        function tryEnterFullscreen(callback) {
            var docEl = document.documentElement;
            var requestFullscreen =
                docEl.requestFullscreen ||
                docEl.mozRequestFullScreen ||
                docEl.webkitRequestFullscreen ||
                docEl.msRequestFullscreen;
            var result = null;

            if (!requestFullscreen) {
                callback(false);
                return;
            }

            try {
                result = requestFullscreen.call(docEl);
            } catch (err) {
                callback(false);
                return;
            }

            if (result && typeof result.then === 'function') {
                result.then(function () {
                    callback(true);
                }, function () {
                    callback(false);
                });
            } else {
                callback(true);
            }
        }

        function startQuizSession() {
            isQuizActive = true;

            if (startOverlay) startOverlay.style.display = 'none';
            if (quizArea) quizArea.style.display = 'block';

            loadQuestion('');
            startHeartbeat();

            if (!antiCheatEnabled) {
                enableAntiCheat();
                antiCheatEnabled = true;
            }
        }

        function requestJson(url, options, onSuccess, onFailure) {
            var xhr = new XMLHttpRequest();
            var method = options && options.method ? options.method : 'GET';
            var body = options && options.body ? options.body : null;

            xhr.open(method, url, true);
            if (typeof body === 'string') {
                xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded; charset=UTF-8');
            }
            xhr.onreadystatechange = function () {
                var data;

                if (xhr.readyState !== 4) return;

                if (xhr.status < 200 || xhr.status >= 300) {
                    if (onFailure) onFailure(new Error('HTTP ' + xhr.status));
                    return;
                }

                try {
                    data = JSON.parse(xhr.responseText);
                } catch (err) {
                    if (onFailure) onFailure(err);
                    return;
                }

                if (onSuccess) onSuccess(data);
            };
            xhr.onerror = function () {
                if (onFailure) onFailure(new Error('Network error'));
            };
            xhr.send(body);
        }

        function createFormData(fields) {
            var formData;
            var key;

            if (window.FormData) {
                formData = new FormData();
                for (key in fields) {
                    if (Object.prototype.hasOwnProperty.call(fields, key) && fields[key] !== null && fields[key] !== undefined) {
                        formData.append(key, fields[key]);
                    }
                }
                return formData;
            }

            formData = [];
            for (key in fields) {
                if (Object.prototype.hasOwnProperty.call(fields, key) && fields[key] !== null && fields[key] !== undefined) {
                    formData.push(encodeURIComponent(key) + '=' + encodeURIComponent(fields[key]));
                }
            }
            return formData.join('&');
        }

        function loadQuestion(action) {
            var url = action ? '../api/next_question.php?action=' + encodeURIComponent(action) : '../api/next_question.php';

            selectedChoiceId = null;
            if (nextBtn) nextBtn.disabled = true;
            if (questionText) questionText.innerText = 'Loading question...';

            requestJson(url, {}, function (data) {
                var question;
                var letters = ['A', 'B', 'C', 'D'];
                var i;
                var choice;
                var optionDiv;

                if (data.status === 'success') {
                    if (data.data && data.data.quiz_completed) {
                        isQuizActive = false;
                        clearInterval(timerInterval);
                        clearInterval(heartbeatInterval);
                        window.location.href = 'submit.php';
                        return;
                    }

                    question = data.data.question;
                    if (questionText) questionText.innerText = question.question_text;
                    if (progressText) {
                        progressText.innerText = 'Question ' + data.data.current_question_number + ' of ' + data.data.total_questions;
                    }

                    if (choicesContainer) {
                        choicesContainer.innerHTML = '';
                        for (i = 0; i < question.choices.length; i++) {
                            choice = question.choices[i];
                            optionDiv = document.createElement('div');
                            optionDiv.className = 'choice-option';
                            optionDiv.setAttribute('data-choice-id', choice.id);
                            optionDiv.innerHTML =
                                '<span class="choice-letter">' + escapeHtml(letters[i] || '') + '</span>' +
                                '<span class="choice-content">' + escapeHtml(choice.choice_text) + '</span>';
                            attachChoiceHandler(optionDiv, choice.id);
                            choicesContainer.appendChild(optionDiv);
                        }
                    }

                    if (violationCountDisplay) {
                        violationCountDisplay.innerText = data.data.violation_count;
                    }

                    startTimer(data.data.timer_seconds);
                } else {
                    showLoadRetry(data.message || 'Failed to load the question.');
                }
            }, function () {
                showLoadRetry('Connection error while loading the question.');
            });
        }

        function attachChoiceHandler(optionDiv, choiceId) {
            optionDiv.onclick = function () {
                selectChoice(optionDiv, choiceId);
            };
        }

        function showLoadRetry(message) {
            clearInterval(timerInterval);
            if (questionText) questionText.innerText = message;
            if (choicesContainer) {
                choicesContainer.innerHTML =
                    '<button type="button" id="retry-load-btn" class="btn btn-primary" style="width: auto;">Retry Loading Question</button>';
            }
            if (nextBtn) nextBtn.disabled = true;

            setTimeout(function () {
                var retryBtn = document.getElementById('retry-load-btn');
                if (retryBtn) {
                    retryBtn.onclick = function () {
                        loadQuestion('');
                    };
                }
            }, 0);
        }

        function selectChoice(element, choiceId) {
            var selected;

            if (choicesContainer) {
                selected = choicesContainer.querySelector('.choice-option.selected');
                if (selected) selected.className = selected.className.replace(/\s*selected/g, '');
            }

            if (element.className.indexOf('selected') === -1) {
                element.className += ' selected';
            }

            selectedChoiceId = choiceId;
            pendingChoiceId = choiceId;
            if (nextBtn) nextBtn.disabled = false;

            saveAnswerToServer(choiceId, function () {
                if (pendingChoiceId === choiceId) {
                    pendingChoiceId = null;
                }
            }, function () {
                pendingChoiceId = choiceId;
            });
        }

        function saveAnswerToServer(choiceId, onSuccess, onFailure) {
            if (!isQuizActive) {
                if (onFailure) onFailure();
                return;
            }

            requestJson('../api/save_answer.php', {
                method: 'POST',
                body: createFormData({ choice_id: choiceId })
            }, function (data) {
                if (data.status === 'success') {
                    if (onSuccess) onSuccess(data);
                } else if (onFailure) {
                    onFailure(data);
                }
            }, function (err) {
                if (onFailure) onFailure(err);
            });
        }

        if (nextBtn) {
            nextBtn.onclick = function () {
                advanceQuestion(false);
            };
        }

        function advanceQuestion(fromTimer) {
            var currentChoice = selectedChoiceId || pendingChoiceId;

            clearInterval(timerInterval);

            if (currentChoice) {
                if (nextBtn) nextBtn.disabled = true;
                saveAnswerToServer(currentChoice, function () {
                    pendingChoiceId = null;
                    loadQuestion('advance');
                }, function () {
                    if (fromTimer) {
                        loadQuestion('advance');
                    } else {
                        pendingChoiceId = currentChoice;
                        if (nextBtn) nextBtn.disabled = false;
                        alert('Could not save your answer yet. Please check your connection and tap Next Question again.');
                        startTimer(Math.max(currentTimerVal, 5));
                    }
                });
            } else {
                loadQuestion('advance');
            }
        }

        function startTimer(seconds) {
            clearInterval(timerInterval);
            currentTimerVal = parseInt(seconds, 10) || 0;
            updateTimerDisplay();

            timerInterval = setInterval(function () {
                currentTimerVal--;
                updateTimerDisplay();

                if (currentTimerVal <= 0) {
                    clearInterval(timerInterval);
                    advanceQuestion(true);
                }
            }, 1000);
        }

        function updateTimerDisplay() {
            if (!timerDisplay) return;

            timerDisplay.innerText = currentTimerVal;
            if (timerDisplay.parentElement) {
                if (currentTimerVal <= 5) {
                    timerDisplay.parentElement.style.color = '#f43f5e';
                    timerDisplay.parentElement.style.borderColor = '#f43f5e';
                } else {
                    timerDisplay.parentElement.style.color = '';
                    timerDisplay.parentElement.style.borderColor = '';
                }
            }
        }

        function startHeartbeat() {
            clearInterval(heartbeatInterval);
            heartbeatInterval = setInterval(function () {
                if (!isQuizActive) return;

                requestJson('../api/heartbeat.php', {}, function (data) {
                    if (data.status === 'error') {
                        alert(data.message);
                        window.location.href = 'submit.php';
                    } else if (data.data && data.data.time_expired) {
                        advanceQuestion(true);
                    }
                }, function () {
                    if (window.console && console.warn) {
                        console.warn('Heartbeat failed connection check.');
                    }
                });
            }, 5000);
        }

        function enableAntiCheat() {
            document.addEventListener('contextmenu', preventDefaultAction);
            document.addEventListener('copy', preventDefaultAction);
            document.addEventListener('paste', preventDefaultAction);
            document.addEventListener('cut', preventDefaultAction);
            document.addEventListener('keydown', handleKeyRestrictions);
            window.addEventListener('blur', handleWindowBlur);
            document.addEventListener('visibilitychange', handleVisibilityChange);

            if (!compatibleMode) {
                document.addEventListener('fullscreenchange', handleFullscreenChange);
                document.addEventListener('webkitfullscreenchange', handleFullscreenChange);
                document.addEventListener('mozfullscreenchange', handleFullscreenChange);
                document.addEventListener('MSFullscreenChange', handleFullscreenChange);
            }
        }

        function preventDefaultAction(e) {
            if (e && e.preventDefault) e.preventDefault();
            reportViolation('shortcut_attempt', 'Student attempted blocked interaction: ' + (e ? e.type : 'unknown'));
        }

        function handleKeyRestrictions(e) {
            var key = e.key || '';
            var ctrl = !!(e.ctrlKey || e.metaKey);
            var shift = !!e.shiftKey;
            var blocked = false;
            var reason = '';

            if (key === 'F12') {
                blocked = true;
                reason = 'F12 Developer Tools';
            } else if (ctrl && shift && /^(i|j|c)$/i.test(key)) {
                blocked = true;
                reason = 'Developer Tools hotkey combination';
            } else if (ctrl && /^(u|a|c|v|x|s)$/i.test(key)) {
                blocked = true;
                reason = 'Blocked control shortcut';
            }

            if (blocked) {
                if (e.preventDefault) e.preventDefault();
                reportViolation('shortcut_attempt', 'Student pressed blocked key: ' + reason);
            }
        }

        function handleWindowBlur() {
            if (!isQuizActive) return;
            reportViolation('focus_loss', 'Student window lost focus.');
        }

        function handleVisibilityChange() {
            if (!isQuizActive) return;
            if (document.hidden) {
                reportViolation('tab_change', 'Student switched tabs or minimized window.');
            }
        }

        function handleFullscreenChange() {
            var isFullscreen =
                document.fullscreenElement ||
                document.webkitFullscreenElement ||
                document.mozFullScreenElement ||
                document.msFullscreenElement;

            if (!isFullscreen && isQuizActive && !compatibleMode) {
                reportViolation('fullscreen_exit', 'Student exited fullscreen mode.');
            }
        }

        function reportViolation(type, details) {
            var now;
            var fields;

            if (!isQuizActive) return;

            isQuizActive = false;
            clearInterval(timerInterval);

            now = new Date().getTime();
            if (now - lastViolationTime < 1000) {
                isQuizActive = true;
                startTimer(currentTimerVal);
                return;
            }
            lastViolationTime = now;

            fields = {
                event_type: type,
                details: details
            };

            if (selectedChoiceId) {
                fields.choice_id = selectedChoiceId;
            }

            requestJson('../api/violation.php', {
                method: 'POST',
                body: createFormData(fields)
            }, function (data) {
                if (data.status === 'success') {
                    if (violationCountDisplay) {
                        violationCountDisplay.innerText = data.data.violation_count;
                    }

                    if (data.data && data.data.action === 'lockout') {
                        clearInterval(heartbeatInterval);
                        alert('VIOLATION LIMIT REACHED!\nYour exam session has been terminated and flagged for review.');
                        window.location.href = 'submit.php?reason=lockout';
                    } else {
                        alert('Anti-Cheat Warning!\nViolation logged: ' + details + '\nMoving to the next question.');

                        if (!compatibleMode && !isFullscreenActive()) {
                            showFullscreenOverlay();
                        } else {
                            isQuizActive = true;
                            loadQuestion('');
                        }
                    }
                } else {
                    isQuizActive = true;
                    startTimer(currentTimerVal);
                }
            }, function () {
                isQuizActive = true;
                startTimer(currentTimerVal);
            });
        }

        function isFullscreenActive() {
            return !!(
                document.fullscreenElement ||
                document.webkitFullscreenElement ||
                document.mozFullScreenElement ||
                document.msFullscreenElement
            );
        }

        function showFullscreenOverlay() {
            var titleEl;
            var descEl;

            isQuizActive = false;
            clearInterval(timerInterval);

            if (startOverlay) {
                startOverlay.style.display = 'flex';
                titleEl = startOverlay.querySelector('.brand-title');
                if (titleEl) titleEl.innerText = 'Fullscreen Exited!';
                descEl = startOverlay.querySelector('p[style*="color: var(--text-muted)"]');
                if (descEl) {
                    descEl.innerHTML = 'You have exited fullscreen mode. This is a violation.<br>Please click the button below to re-enter fullscreen and continue your exam.';
                }
                if (startBtn) {
                    startBtn.disabled = false;
                    startBtn.innerText = 'Re-enter Fullscreen & Resume';
                }
            }

            if (quizArea) quizArea.style.display = 'none';
        }

        function escapeHtml(text) {
            if (!text) return '';
            return String(text)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }
    });
}());
