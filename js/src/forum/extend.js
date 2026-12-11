import Extend from 'flarum/common/extenders';
import Discussion from 'flarum/common/models/Discussion';

/*
 * `discussion.likesCount()` for GNDiscussionCard: the field comes from
 * extend.php (DiscussionResource), like flarum/likes does for Post.
 */
export default [new Extend.Model(Discussion).attribute('likesCount')];
