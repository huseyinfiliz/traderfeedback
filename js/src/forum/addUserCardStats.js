import { extend } from 'flarum/common/extend';
import UserCard from 'flarum/forum/components/UserCard';
import Icon from 'flarum/common/components/Icon';

export default function addUserCardStats() {
  // Show statistics on profile cards and hovercards.
  extend(UserCard.prototype, 'infoItems', function (items) {
    const user = this.attrs.user;

    if (!user || !user.traderStats()) return;

    const stats = user.traderStats();
    const score = Math.round(stats.score());
    const total = stats.positiveCount() + stats.neutralCount() + stats.negativeCount();

    if (total > 0) {
      items.add(
        'traderScore',
        <div className="TraderScore">
          <Icon name="fas fa-cart-shopping" />
          <span className="TraderScore-value"> {score}%</span>
        </div>,
        10
      );
    }
  });
}
