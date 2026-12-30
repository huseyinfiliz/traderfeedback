import app from 'flarum/forum/app';
import addUserProfilePage from './addUserProfilePage';
import addUserControls from './addUserControls';
import addUserCardStats from './addUserCardStats';
import addPostBadge from './addPostBadge';
import addPostControls from './addPostControls';
import addDiscussionControls from './addDiscussionControls';
import addPostFooterButton from './addPostFooterButton';
import FeedbackModal from './modals/FeedbackModal';
import registerNotifications from './notifications';

export { default as extend } from './extend';

app.initializers.add('huseyinfiliz-traderfeedback', () => {
  // Register modal globally
  (app as any).feedbackModal = FeedbackModal;

  // Register notification components
  registerNotifications();

  // Add pages and controls
  addUserProfilePage();
  addUserControls();
  addUserCardStats();
  addPostBadge();

  // Add feedback actions to posts and discussions.
  addPostControls();
  addDiscussionControls();
  addPostFooterButton();
});
